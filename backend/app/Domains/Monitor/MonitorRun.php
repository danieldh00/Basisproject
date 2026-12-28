<?php

namespace App\Domains\Monitor;

use App\Domains\Monitor\Client\CheckResult;
use App\Domains\Monitor\Client\LogEntry;
use App\Domains\Monitor\Client\MonitorClient;
use App\Domains\Monitor\Client\MonitorFailure;
use App\Domains\Monitor\Client\SslExpiry;
use App\Domains\Project\ProjectWork;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * One run of one monitor (ADR 0071): call it, store the check, move the state, and make tickets and alerts for what
 * changed. A failed call is repeated once straight away. A monitor goes down only after `failures_before_down` failed
 * runs in a row, so one hiccup never opens a ticket. One outage makes one ticket; one recurring log line makes one
 * ticket as long as that ticket is open (the repeats are counted).
 */
final class MonitorRun
{
    /** Errors a second call cannot fix. */
    private const array NO_RETRY = ['blocked_url', 'unauthorized', 'forbidden', 'unsupported_contract'];

    /** At most this many new log tickets per run; a flood of different lines never floods the board. */
    private const int MAX_NEW_LOG_TICKETS = 5;

    public function __construct(
        private readonly MonitorClient $client,
        private readonly MonitorTickets $tickets,
        private readonly MonitorAlerts $alerts,
        private readonly ProjectWork $work,
    ) {}

    public function run(Monitor $monitor): void
    {
        $credential = $monitor->kind === 'health' ? MonitorCredential::query()->select(['id', 'monitor_id', 'token', 'access_client_id', 'access_client_secret'])->where('monitor_id', $monitor->id)->first() : null;
        if ($monitor->kind === 'health' && $credential === null) {
            $monitor->rest('no_secret'); // Not an outage: the owner still has to set the token.

            return;
        }
        $result = $this->client->check($monitor, $credential);
        if ($result->failed() && ! in_array($result->error, self::NO_RETRY, true)) {
            usleep(max(0, config()->integer('services.monitors.retry_delay_ms')) * 1000);
            $result = $this->client->check($monitor, $credential);
        }
        $this->apply($monitor, $result);
        $this->checkCertificate($monitor);

        if ($monitor->kind === 'health' && $credential !== null && ! $result->failed()) {
            $this->pullLogs($monitor, $credential);
        }
    }

    private function apply(Monitor $monitor, CheckResult $result): void
    {
        $now = CarbonImmutable::now();
        $previous = $monitor->state;
        $failures = $result->failed() ? $monitor->failures + 1 : 0;
        $state = match (true) {
            ! $result->failed() => $result->state,
            $failures >= max(1, config()->integer('services.monitors.failures_before_down')) => 'down',
            default => $previous,
        };

        MonitorCheck::query()->create([
            'monitor_id' => $monitor->id,
            'checked_at' => $now,
            'ok' => ! $result->failed(),
            'state' => $result->state,
            'status' => $result->status,
            'latency_ms' => $result->latencyMs,
            'error' => $result->error,
        ]);

        $monitor->forceFill([
            'failures' => min($failures, 32000),
            'state' => $state,
            'state_since' => $state === $previous ? $monitor->state_since : $now,
            'last_checked_at' => $now,
            'last_ok_at' => $result->failed() ? $monitor->last_ok_at : $now,
            'last_status' => $result->status,
            'last_latency_ms' => $result->latencyMs,
            'last_error' => $result->error,
            'app_version' => $result->version ?? $monitor->app_version,
            'details' => $result->details ?? $monitor->details,
        ])->save();

        if ($state === 'down' && $monitor->muted()) {
            return; // Maintenance: the state shows, but no ticket and no alert; the next run after the mute makes them.
        }
        if ($state === 'down') {
            $this->down($monitor, $result);
        } elseif ($previous === 'down') {
            $this->recovered($monitor, $now);
        }
    }

    private function down(Monitor $monitor, CheckResult $result): void
    {
        $open = MonitorIncident::query()->select(MonitorIncident::COLUMNS)
            ->where('monitor_id', $monitor->id)->where('kind', 'down')->whereNull('resolved_at')->first();
        if ($open !== null) {
            $open->forceFill(['occurrences' => $open->occurrences + 1, 'last_seen_at' => CarbonImmutable::now()])->save();

            return;
        }
        $taskId = $this->tickets->down($monitor, $result);
        try {
            MonitorIncident::query()->create([
                'monitor_id' => $monitor->id,
                'kind' => 'down',
                'fingerprint' => 'down',
                'title' => mb_substr($monitor->name.' is down', 0, 200),
                'task_id' => $taskId,
                'occurrences' => 1,
                'first_seen_at' => CarbonImmutable::now(),
                'last_seen_at' => CarbonImmutable::now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return;
        }
        $lines = [
            "{$monitor->name} gaf {$monitor->failures} controles achter elkaar geen gezond antwoord.",
            'Oorzaak: '.MonitorErrors::dutch($result->error),
        ];
        if ($taskId !== null) {
            $lines[] = 'Er is een ticket op het bord gezet.';
        }
        $this->alerts->send($monitor, 'down', $lines, $taskId);
    }

    private function recovered(Monitor $monitor, CarbonImmutable $now): void
    {
        $open = MonitorIncident::query()->select(MonitorIncident::COLUMNS)
            ->where('monitor_id', $monitor->id)->where('kind', 'down')->whereNull('resolved_at')->first();
        if ($open === null) {
            return;
        }
        $open->forceFill(['resolved_at' => $now])->save();
        if ($open->task_id !== null) {
            $this->tickets->note($open->task_id, 'Recovered: the application answered healthy again at '.$now->utc()->format('Y-m-d H:i').' UTC. Check the cause before marking this task done.');
        }
        if ($monitor->muted()) {
            return;
        }
        $this->alerts->send($monitor, 'recovered', ["{$monitor->name} antwoordt weer gezond sinds ".$now->setTimezone('Europe/Amsterdam')->format('H:i').'.'], $open->task_id);
    }

    /** At most every 6 hours: when does the certificate expire, and is that soon enough for a ticket (ADR 0072). */
    private function checkCertificate(Monitor $monitor): void
    {
        $now = CarbonImmutable::now();
        if (! str_starts_with($monitor->url, 'https://') || ($monitor->ssl_checked_at !== null && $monitor->ssl_checked_at->gt($now->subHours(6)))) {
            return;
        }
        $expires = SslExpiry::of($monitor->url) ?? $monitor->ssl_expires_at;
        $monitor->forceFill(['ssl_checked_at' => $now, 'ssl_expires_at' => $expires])->save();
        if ($expires === null) {
            return;
        }

        $open = MonitorIncident::query()->select(MonitorIncident::COLUMNS)
            ->where('monitor_id', $monitor->id)->where('kind', 'ssl')->whereNull('resolved_at')->first();
        if ($expires->gt($now->addDays(Monitor::SSL_WARN_DAYS))) {
            $open?->forceFill(['resolved_at' => $now])->save();

            return;
        }
        if ($open !== null || $monitor->muted()) {
            return;
        }
        $taskId = $this->tickets->ssl($monitor, $expires);
        try {
            MonitorIncident::query()->create([
                'monitor_id' => $monitor->id,
                'kind' => 'ssl',
                'fingerprint' => 'ssl',
                'title' => mb_substr($monitor->name.' certificate expires', 0, 200),
                'task_id' => $taskId,
                'occurrences' => 1,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            return;
        }
        $days = max(0, (int) floor($now->diffInDays($expires, false)));
        $lines = ["Het certificaat van {$monitor->name} verloopt over {$days} dagen (".$expires->setTimezone('Europe/Amsterdam')->format('d-m-Y').').'];
        if ($taskId !== null) {
            $lines[] = 'Er is een ticket op het bord gezet.';
        }
        $this->alerts->send($monitor, 'ssl', $lines, $taskId);
    }

    private function pullLogs(Monitor $monitor, MonitorCredential $credential): void
    {
        try {
            $page = $this->client->logs($monitor, $credential);
        } catch (MonitorFailure $e) {
            $monitor->forceFill(['logs_error' => $e->reason])->save();

            return;
        }
        if (! $monitor->muted()) {
            $this->ingest($monitor, $page->entries);
        }
        $monitor->forceFill(['logs_error' => null, 'log_cursor' => $page->cursor])->save();
    }

    /**
     * @param  list<LogEntry>  $entries
     */
    private function ingest(Monitor $monitor, array $entries): void
    {
        if ($entries === []) {
            return;
        }
        /** @var array<string, array{entry: LogEntry, count: int}> $groups */
        $groups = [];
        foreach ($entries as $entry) {
            $groups[$entry->fingerprint] = ['entry' => $entry, 'count' => ($groups[$entry->fingerprint]['count'] ?? 0) + 1];
        }

        $open = MonitorIncident::query()->select(MonitorIncident::COLUMNS)
            ->where('monitor_id', $monitor->id)->where('kind', 'log')->whereNull('resolved_at')
            ->whereIn('fingerprint', array_keys($groups))->get()->keyBy('fingerprint');
        $openTaskIds = [];
        foreach ($open as $incident) {
            if ($incident->task_id !== null) {
                $openTaskIds[] = $incident->task_id;
            }
        }
        $stillOpen = $this->work->openTaskIds($openTaskIds);
        $now = CarbonImmutable::now();
        $canTicket = $monitor->project_id !== null && $this->work->acceptsTickets($monitor->project_id);

        $made = 0;
        $new = [];
        $taskIds = [];
        foreach ($groups as $fingerprint => $group) {
            $incident = $open->get($fingerprint);
            $ticketGone = $incident !== null && ($incident->task_id === null ? $canTicket : ! in_array($incident->task_id, $stillOpen, true));
            if ($incident !== null && $ticketGone) {
                // The ticket was done or deleted (task_id is nulled on delete), or none was made yet: a new ticket.
                $incident->forceFill(['resolved_at' => $now])->save();
                $incident = null;
            }
            if ($incident !== null) {
                $incident->forceFill(['occurrences' => $incident->occurrences + $group['count'], 'last_seen_at' => $now])->save();

                continue;
            }
            $taskId = $made < self::MAX_NEW_LOG_TICKETS ? $this->tickets->log($monitor, $group['entry'], $group['count']) : null;
            $made++;
            try {
                MonitorIncident::query()->create([
                    'monitor_id' => $monitor->id,
                    'kind' => 'log',
                    'fingerprint' => $fingerprint,
                    'title' => mb_substr($group['entry']->message, 0, 200),
                    'task_id' => $taskId,
                    'occurrences' => $group['count'],
                    'first_seen_at' => $group['entry']->time,
                    'last_seen_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }
            $new[] = $group['entry'];
            if ($taskId !== null) {
                $taskIds[] = $taskId;
            }
        }

        if ($new !== []) {
            $lines = array_map(static fn (LogEntry $entry): string => '['.$entry->level.'] '.mb_substr(str_replace("\n", ' ', $entry->message), 0, 160), array_slice($new, 0, 5));
            if (count($new) > 5) {
                array_push($lines, '… en '.(count($new) - 5).' andere.');
            }
            if ($taskIds !== []) {
                $lines[] = count($taskIds) === 1 ? 'Er is een ticket op het bord gezet.' : count($taskIds).' tickets op het bord gezet.';
            }
            $this->alerts->send($monitor, 'log', $lines, count($taskIds) === 1 ? $taskIds[0] : null);
        }
    }
}
