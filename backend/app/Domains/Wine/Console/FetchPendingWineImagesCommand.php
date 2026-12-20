<?php

namespace App\Domains\Wine\Console;

use App\Domains\Wine\FetchWineImageJob;
use App\Domains\Wine\Wine;
use Illuminate\Console\Command;

/**
 * Scheduled every five minutes (routes/console.php, ADR 0067): queues the photo download again for every wine that has
 * a link but no stored photo and no error yet. Covers a lost job (worker restart, deploy). The job is unique per wine
 * and link, so this never piles up.
 */
final class FetchPendingWineImagesCommand extends Command
{
    protected $signature = 'wines:fetch-images';

    protected $description = 'Zet de foto-download klaar voor wijnen die nog wachten op hun flesfoto';

    public function handle(): int
    {
        $queued = 0;
        $pending = Wine::query()
            ->select(['id', 'image_url'])
            ->whereNull('archived_at')
            ->whereNotNull('image_url')
            ->whereNull('image_error')
            ->whereDoesntHave('image', static fn ($query) => $query->whereColumn('wine_images.source_url', 'wines.image_url'))
            ->get();
        foreach ($pending as $wine) {
            if ($wine->image_url !== null) {
                FetchWineImageJob::dispatch($wine->id, $wine->image_url);
                $queued++;
            }
        }
        $this->info($queued.' foto-downloads klaargezet.');

        return self::SUCCESS;
    }
}
