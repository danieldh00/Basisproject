<?php

namespace App\Domains\Monitor;

use App\Domains\Monitor\Client\CheckResult;
use App\Domains\Monitor\Client\LogEntry;
use App\Domains\Project\ProjectWork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Makes the tickets of the status monitor: a task on the board of the monitor's project (ADR 0071). The text is
 * English because builders read it over MCP. A ticket that cannot be made (no project, archived project, full board)
 * is logged and skipped: the monitor itself keeps working.
 */
final class MonitorTickets
{
    public function __construct(private readonly ProjectWork $work) {}

    /** The ticket for an outage; null when the monitor has no project or the ticket could not be made. */
    public function down(Monitor $monitor, CheckResult $result): ?string
    {
        $lines = [
            "The status monitor could not get a healthy answer from \"{$monitor->name}\" in {$monitor->failures} checks in a row (every 15 minutes).",
            '',
            'What went wrong: '.MonitorErrors::english($result->error),
        ];
        if ($result->status !== null) {
            $lines[] = 'Last HTTP status: '.$result->status;
        }
        foreach ($result->details ?? [] as $check) {
            if ($check['status'] !== 'ok') {
                $lines[] = "Failing check: {$check['name']} ({$check['status']})".($check['detail'] !== null ? ': '.$check['detail'] : '');
            }
        }
        $lines[] = '';
        $lines[] = 'The monitor adds a note here when the application is back. Mark this task done when the cause is fixed.';

        return $this->create($monitor, "[Monitor] {$monitor->name} is down", implode("\n", $lines));
    }

    /** The ticket for an urgent log entry (seen $count times in this run). */
    public function log(Monitor $monitor, LogEntry $entry, int $count): ?string
    {
        $first = trim(strtok($entry->message, "\n") ?: $entry->message);
        $title = "[Monitor] {$monitor->name}: ".(mb_strlen($first) > 120 ? mb_substr($first, 0, 119).'…' : $first);
        $lines = [
            "Urgent log entry reported by the health API of \"{$monitor->name}\".",
            '',
            'Level: '.$entry->level,
            'Time: '.$entry->time->format('Y-m-d H:i').' UTC',
            'Message: '.$entry->message,
        ];
        if ($entry->context !== null) {
            $lines[] = 'Context: '.$entry->context;
        }
        $lines[] = '';
        $lines[] = $count > 1 ? "Seen {$count} times in the last check." : 'Seen once in the last check.';
        $lines[] = 'The monitor counts repeats of this entry instead of making a second ticket while this one is open.';

        return $this->create($monitor, $title, implode("\n", $lines));
    }

    /** The ticket for a certificate that expires soon (or already has). */
    public function ssl(Monitor $monitor, CarbonImmutable $expires): ?string
    {
        $description = "The TLS certificate of \"{$monitor->name}\" ({$monitor->url}) expires on {$expires->utc()->format('Y-m-d')} UTC.\n\n"
            .'Renew it before then (or check that automatic renewal works). The monitor makes no second ticket for this and closes the problem itself once the certificate is valid for more than '.Monitor::SSL_WARN_DAYS.' days.';

        return $this->create($monitor, "[Monitor] {$monitor->name}: certificate expires {$expires->utc()->format('Y-m-d')}", $description);
    }

    /** A line under the ticket, for example that the application recovered. */
    public function note(string $taskId, string $note): void
    {
        try {
            $this->work->appendToTask($taskId, $note);
        } catch (Throwable $e) {
            Log::warning('Monitor ticket note failed', ['error' => $e::class]);
        }
    }

    private function create(Monitor $monitor, string $title, string $description): ?string
    {
        if ($monitor->project_id === null || ! $this->work->acceptsTickets($monitor->project_id)) {
            return null;
        }
        try {
            $task = $this->work->addTask($monitor->project_id, mb_substr($title, 0, 200), null, mb_substr($description, 0, 9000));

            return $task['id'];
        } catch (Throwable $e) {
            Log::warning('Monitor ticket could not be made', ['monitor' => $monitor->name, 'error' => $e::class]);

            return null;
        }
    }
}
