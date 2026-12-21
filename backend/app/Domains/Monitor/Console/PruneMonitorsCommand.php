<?php

namespace App\Domains\Monitor\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Checks older than 30 days go; log incidents not seen for 30 days are closed; closed incidents go after 90 days (ADR 0071).
 */
final class PruneMonitorsCommand extends Command
{
    protected $signature = 'monitors:prune';

    protected $description = 'Delete old monitor checks and closed incidents';

    public function handle(): int
    {
        $checks = DB::table('monitor_checks')->where('checked_at', '<', now()->subDays(30))->delete();
        DB::table('monitor_incidents')->whereNull('resolved_at')->where('kind', 'log')->where('last_seen_at', '<', now()->subDays(30))->update(['resolved_at' => now()]);
        $incidents = DB::table('monitor_incidents')->whereNotNull('resolved_at')->where('resolved_at', '<', now()->subDays(90))->delete();
        $this->info(sprintf('%d check(s) and %d incident(s) removed.', $checks, $incidents));

        return self::SUCCESS;
    }
}
