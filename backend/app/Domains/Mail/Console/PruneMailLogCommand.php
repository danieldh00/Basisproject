<?php

namespace App\Domains\Mail\Console;

use App\Domains\Mail\MailLogEntry;
use Illuminate\Console\Command;

/** Removes maillog rows older than the retention period (ADR 0049). */
final class PruneMailLogCommand extends Command
{
    protected $signature = 'mail:prune-log';

    protected $description = 'Verwijdert maillog-regels ouder dan 90 dagen';

    public function handle(): int
    {
        $count = MailLogEntry::query()->toBase()->where('created_at', '<', now()->subDays(MailLogEntry::RETENTION_DAYS))->delete();
        $this->info("{$count} regel(s) verwijderd.");

        return self::SUCCESS;
    }
}
