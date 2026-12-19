<?php

namespace App\Domains\Recipe;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fetches the photo of a recipe from the link Claude sent (ADR 0061). A permanent problem (blocked address, not an
 * image, too big) is stored as `image_error` on the recipe, where get-recipe shows it so Claude can send another link;
 * a temporary one is retried once. Whatever else goes wrong also ends as an `image_error` (never a recipe that stays
 * "pending" for ever), and `recipes:fetch-images` queues the job again for a recipe that is still waiting.
 */
final class FetchRecipeImageJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 2;

    public int $backoff = 60;

    /** Below the worker's own limit, so a hung download ends here and not as a silent kill. */
    public int $timeout = 45;

    /** One waiting job per recipe and link: the sweep may queue again without piling up. */
    public int $uniqueFor = 900;

    public function __construct(public readonly string $recipeId, public readonly string $url) {}

    public function uniqueId(): string
    {
        return $this->recipeId.'|'.hash('sha256', $this->url);
    }

    public function handle(RecipeImageFetcher $fetcher): void
    {
        $recipe = Recipe::queryForApi()->find($this->recipeId);
        // Replaced by a newer link or removed meanwhile: this download is out of date.
        if ($recipe === null || $recipe->image_url !== $this->url) {
            return;
        }
        // Already downloaded (a second queued copy): nothing to do.
        if (RecipeImage::query()->where('recipe_id', $recipe->id)->where('source_url', $this->url)->exists()) {
            if ($recipe->image_error !== null) {
                $recipe->image_error = null;
                $recipe->save();
            }

            return;
        }
        try {
            $result = $fetcher->fetch($this->url);
        } catch (ConnectionException $e) {
            throw $e; // temporary: the queue tries again
        } catch (Throwable $e) {
            // A bug or a refusal that a second try will not change: say so right away, not after the retry.
            $this->report($e);
            $recipe->image_error = self::describe($e);
            $recipe->save();

            return;
        }
        if (is_string($result)) {
            $recipe->image_error = $result;
            $recipe->save();

            return;
        }
        RecipeImage::query()->updateOrCreate(['recipe_id' => $recipe->id], $result + ['source_url' => $this->url]);
        $recipe->image_error = null;
        $recipe->save();
    }

    /** Called once the retries are used up, whatever the exception was: the recipe says so instead of staying "pending". */
    public function failed(Throwable $exception): void
    {
        $this->report($exception);
        $recipe = Recipe::queryForApi()->find($this->recipeId);
        if ($recipe !== null && $recipe->image_url === $this->url) {
            $recipe->image_error = $exception instanceof ConnectionException ? 'download' : self::describe($exception);
            $recipe->save();
        }
    }

    private function report(Throwable $exception): void
    {
        Log::warning('Recipe photo download failed', ['recipe' => $this->recipeId, 'exception' => $exception::class, 'message' => $exception->getMessage()]);
    }

    /** "job:ClassName: message" for the owner and Claude (get-recipe), links and line breaks removed, at most 300 characters. */
    private static function describe(Throwable $exception): string
    {
        $message = preg_replace(['#https?://\S+#i', '/\s+/'], ['<url>', ' '], $exception->getMessage()) ?? '';

        return mb_substr('job:'.class_basename($exception).($message === '' ? '' : ': '.trim($message)), 0, 300);
    }
}
