<?php

namespace App\Domains\ExternalSource\Console;

use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\Sync\SyncExternalSourceJob;
use Illuminate\Console\Command;

/**
 * Scheduled every 5 minutes (routes/console.php): queues one sync job per enabled source.
 */
final class SyncExternalSourcesCommand extends Command
{
    protected $signature = 'external-sources:sync';

    protected $description = 'Zet een sync klaar voor elke actieve externe bron';

    public function handle(): int
    {
        $sources = ExternalSource::query()->select('id')->where('enabled', true)->orderBy('name')->get();
        foreach ($sources as $source) {
            SyncExternalSourceJob::dispatch($source->id);
        }
        $this->info(sprintf('%d sync(s) klaargezet.', $sources->count()));

        return self::SUCCESS;
    }
}
