<?php

namespace App\Domains\Wine;

use App\Domains\Recipe\RecipeImageFetcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fetches the bottle photo of a wine from the link Claude sent (ADR 0067, same way as ADR 0061). A permanent problem (blocked address, not an
 * image, too big) is stored as `image_error` on the wine, where get-wine shows it so Claude can send another link;
 * a temporary one is retried once. Whatever else goes wrong also ends as an `image_error` (never a wine that stays
 * "pending" for ever), and `wines:fetch-images` queues the job again for a wine that is still waiting.
 */
final class FetchWineImageJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 2;

    public int $backoff = 60;

    /** Below the worker's own limit, so a hung download ends here and not as a silent kill. */
    public int $timeout = 45;

    /** One waiting job per wine and link: the sweep may queue again without piling up. */
    public int $uniqueFor = 900;

    public function __construct(public readonly string $wineId, public readonly string $url) {}

    public function uniqueId(): string
    {
        return $this->wineId.'|'.hash('sha256', $this->url);
    }

    public function handle(RecipeImageFetcher $fetcher): void
    {
        $wine = Wine::queryForApi()->find($this->wineId);
        // Replaced by a newer link or removed meanwhile: this download is out of date.
        if ($wine === null || $wine->image_url !== $this->url) {
            return;
        }
        // Already downloaded (a second queued copy): nothing to do.
        if (WineImage::query()->where('wine_id', $wine->id)->where('source_url', $this->url)->exists()) {
            if ($wine->image_error !== null) {
                $wine->image_error = null;
                $wine->save();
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
            $wine->image_error = self::describe($e);
            $wine->save();

            return;
        }
        if (is_string($result)) {
            $wine->image_error = $result;
            $wine->save();

            return;
        }
        WineImage::query()->updateOrCreate(['wine_id' => $wine->id], $result + ['source_url' => $this->url]);
        $wine->image_error = null;
        $wine->save();
    }

    /** Called once the retries are used up, whatever the exception was: the wine says so instead of staying "pending". */
    public function failed(Throwable $exception): void
    {
        $this->report($exception);
        $wine = Wine::queryForApi()->find($this->wineId);
        if ($wine !== null && $wine->image_url === $this->url) {
            $wine->image_error = $exception instanceof ConnectionException ? 'download' : self::describe($exception);
            $wine->save();
        }
    }

    private function report(Throwable $exception): void
    {
        Log::warning('Wine photo download failed', ['wine' => $this->wineId, 'exception' => $exception::class, 'message' => $exception->getMessage()]);
    }

    /** "job:ClassName: message" for the owner and Claude (get-wine), links and line breaks removed, at most 300 characters. */
    private static function describe(Throwable $exception): string
    {
        $message = preg_replace(['#https?://\S+#i', '/\s+/'], ['<url>', ' '], $exception->getMessage()) ?? '';

        return mb_substr('job:'.class_basename($exception).($message === '' ? '' : ': '.trim($message)), 0, 300);
    }
}
