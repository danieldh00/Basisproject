<?php

namespace App\Domains\Project\Console;

use App\Domains\Project\TaskArchive;
use Illuminate\Console\Command;

/**
 * Scheduled every hour (routes/console.php): tasks done for more than a day leave the board (ADR 0039).
 */
final class ArchiveDoneTasksCommand extends Command
{
    protected $signature = 'tasks:archive-done';

    protected $description = 'Archiveer taken die langer dan een dag afgerond zijn';

    public function handle(TaskArchive $archive): int
    {
        $this->info(sprintf('%d taak/taken gearchiveerd.', $archive->archiveStale()));

        return self::SUCCESS;
    }
}
