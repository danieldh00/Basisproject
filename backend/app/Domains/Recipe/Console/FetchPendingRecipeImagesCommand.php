<?php

namespace App\Domains\Recipe\Console;

use App\Domains\Recipe\FetchRecipeImageJob;
use App\Domains\Recipe\Recipe;
use Illuminate\Console\Command;

/**
 * Scheduled every five minutes (routes/console.php, ADR 0061): queues the photo download again for every recipe that
 * has a link but no stored photo and no error yet. Covers a job that was lost (worker restart, deploy) and the recipes
 * that were saved before the worker could download. The job is unique per recipe and link, so this never piles up.
 */
final class FetchPendingRecipeImagesCommand extends Command
{
    protected $signature = 'recipes:fetch-images';

    protected $description = 'Zet de foto-download klaar voor recepten die nog wachten op hun foto';

    public function handle(): int
    {
        $queued = 0;
        $pending = Recipe::query()
            ->select(['id', 'image_url'])
            ->whereNull('archived_at')
            ->whereNotNull('image_url')
            ->whereNull('image_error')
            ->whereDoesntHave('image', static fn ($query) => $query->whereColumn('recipe_images.source_url', 'recipes.image_url'))
            ->get();
        foreach ($pending as $recipe) {
            if ($recipe->image_url !== null) {
                FetchRecipeImageJob::dispatch($recipe->id, $recipe->image_url);
                $queued++;
            }
        }
        $this->info($queued.' foto-downloads klaargezet.');

        return self::SUCCESS;
    }
}
