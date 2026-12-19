<?php

namespace App\Domains\Recipe;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

/**
 * Fetches the photo of a recipe from the link Claude sent (ADR 0061). A permanent problem (blocked address, not an
 * image, too big) is stored as `image_error` on the recipe, where get-recipe shows it so Claude can send another link;
 * a temporary one is retried once.
 */
final class FetchRecipeImageJob implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(public readonly string $recipeId, public readonly string $url) {}

    public function handle(RecipeImageFetcher $fetcher): void
    {
        $recipe = Recipe::queryForApi()->find($this->recipeId);
        // Replaced by a newer link or removed meanwhile: this download is out of date.
        if ($recipe === null || $recipe->image_url !== $this->url) {
            return;
        }
        $result = $fetcher->fetch($this->url);
        if (is_string($result)) {
            $recipe->image_error = $result;
            $recipe->save();

            return;
        }
        RecipeImage::query()->updateOrCreate(['recipe_id' => $recipe->id], $result + ['source_url' => $this->url]);
        $recipe->image_error = null;
        $recipe->save();
    }

    public function failed(Throwable $exception): void
    {
        $recipe = Recipe::queryForApi()->find($this->recipeId);
        if ($recipe !== null && $recipe->image_url === $this->url && $exception instanceof ConnectionException) {
            $recipe->image_error = 'download';
            $recipe->save();
        }
    }
}
