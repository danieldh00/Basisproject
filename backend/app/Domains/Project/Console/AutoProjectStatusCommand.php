<?php

namespace App\Domains\Project\Console;

use App\Domains\Project\ProjectAutoStatus;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Scheduled every hour (routes/console.php): the project status follows the recent activity (ADR 0056).
 */
final class AutoProjectStatusCommand extends Command
{
    protected $signature = 'projects:auto-status';

    protected $description = 'Zet de projectstatus op basis van recente activiteit';

    public function handle(ProjectAutoStatus $auto): int
    {
        $this->info(sprintf('%d project(en) van status veranderd.', $auto->apply(CarbonImmutable::now())));

        return self::SUCCESS;
    }
}
