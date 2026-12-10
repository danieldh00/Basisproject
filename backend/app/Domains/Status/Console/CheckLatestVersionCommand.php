<?php

namespace App\Domains\Status\Console;

use App\Domains\Status\CheckLatestVersionJob;
use Illuminate\Console\Command;

/** Scheduled every 15 minutes (routes/console.php): queues the check for the latest version of the app (ADR 0044). */
final class CheckLatestVersionCommand extends Command
{
    protected $signature = 'app:check-latest-version';

    protected $description = 'Zet het ophalen van de nieuwste beschikbare versie van de app klaar';

    public function handle(): int
    {
        CheckLatestVersionJob::dispatch();
        $this->info('Controle klaargezet.');

        return self::SUCCESS;
    }
}
