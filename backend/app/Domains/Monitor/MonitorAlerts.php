<?php

namespace App\Domains\Monitor;

use App\Domains\Project\ProjectMembers;
use App\Domains\Push\PushNotifier;
use App\Domains\Push\PushTopic;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells people about a change of a monitor (ADR 0071): a mail to the monitor's own addresses, and a push to the owner
 * and to the members of the monitor's project (whoever has the push part and a subscription, see PushNotifier). A
 * failing mail or push never fails the check.
 */
final class MonitorAlerts
{
    public function __construct(private readonly PushNotifier $push, private readonly ProjectMembers $members) {}

    /**
     * @param  'down'|'recovered'|'log'|'ssl'  $event
     * @param  list<string>  $lines  what to say, one sentence per line
     */
    public function send(Monitor $monitor, string $event, array $lines, ?string $taskId): void
    {
        [$subject, $heading, $pushTitle] = match ($event) {
            'down' => ["Status: {$monitor->name} is niet bereikbaar", "{$monitor->name} is niet bereikbaar", 'Storing'],
            'recovered' => ["Status: {$monitor->name} is hersteld", "{$monitor->name} is hersteld", 'Hersteld'],
            'ssl' => ["Status: certificaat van {$monitor->name} verloopt bijna", "Certificaat van {$monitor->name} verloopt bijna", 'Certificaat verloopt'],
            default => ["Status: urgente logmelding bij {$monitor->name}", "Urgente logmelding bij {$monitor->name}", 'Urgente logmelding'],
        };
        $base = rtrim(config()->string('app.url'), '/');
        [$link, $label] = $taskId !== null && $monitor->project_id !== null
            ? [$base.'/projecten/'.$monitor->project_id.'/melding/'.$taskId, 'Ticket openen']
            : [$base.'/status/'.$monitor->id, 'Status openen'];

        foreach ($monitor->notify_emails as $address) {
            try {
                Mail::to($address)->send(new MonitorAlertMail($subject, $heading, $lines, $link, $label));
            } catch (Throwable $e) {
                Log::warning('Monitor mail failed', ['monitor' => $monitor->name, 'error' => $e::class]);
            }
        }

        $ids = $monitor->project_id === null ? [] : $this->members->userIdsOf($monitor->project_id);
        $users = User::query()->select(['id', 'role', 'blocked_at'])
            ->where(fn ($query) => $query->where('role', UserRole::Owner->value)->orWhereIn('id', $ids))
            ->get();
        foreach ($users as $user) {
            try {
                $this->push->notify($user, PushTopic::Monitors, $pushTitle, $heading, '/status', 'monitor-'.$monitor->id.'-'.$event);
            } catch (Throwable $e) {
                Log::warning('Monitor push failed', ['monitor' => $monitor->name, 'error' => $e::class]);
            }
        }
    }
}
