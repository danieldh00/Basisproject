<?php

namespace App\Domains\Monitor\Console;

use App\Domains\Monitor\CheckMonitorJob;
use App\Domains\Monitor\Monitor;
use Illuminate\Console\Command;

/**
 * Queues one check job per enabled monitor, every 15 minutes (routes/console.php, ADR 0071). One job per monitor, so a
 * slow application never delays the others.
 */
final class CheckMonitorsCommand extends Command
{
    protected $signature = 'monitors:check';

    protected $description = 'Queue a check for every enabled monitor';

    public function handle(): int
    {
        $monitors = Monitor::query()->select('id')->where('enabled', true)->get();
        foreach ($monitors as $monitor) {
            CheckMonitorJob::dispatch($monitor->id);
        }
        $this->info(sprintf('%d monitor(s) queued.', $monitors->count()));

        return self::SUCCESS;
    }
}
