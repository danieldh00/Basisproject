<?php

namespace App\Domains\Monitor;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Checks one monitor in the queue worker (ADR 0071; the app container has no egress). Unique per monitor until it
 * starts, so a "check now" on top of the 15-minute round never runs twice at once. A monitor that was removed or switched
 * off in the meantime is skipped.
 */
final class CheckMonitorJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 600;

    public function __construct(public readonly string $monitorId) {}

    public function uniqueId(): string
    {
        return $this->monitorId;
    }

    public function handle(MonitorRun $run): void
    {
        $monitor = Monitor::query()->select(Monitor::COLUMNS)->find($this->monitorId);
        if ($monitor !== null && $monitor->enabled) {
            $run->run($monitor);
        }
    }
}
