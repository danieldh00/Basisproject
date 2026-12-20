<?php

namespace App\Domains\Wine;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates and changes wines (ADR 0066). Lists (grapes, aromas, sources) are replaced as a whole; `alcohol_pct` is stored
 * in tenths of a percent.
 */
final class WineWriter
{
    /**
     * @param  array<string, mixed>  $input  validated with WineInput::rules(true)
     * @param  array{mime: string, width: int, height: int, size: int, content: string}|null  $upload  a clean photo from ReportImage, instead of `image_url`
     */
    public function create(array $input, ?array $upload = null): Wine
    {
        return DB::transaction(function () use ($input, $upload): Wine {
            // An uploaded photo is stored right away under a marker as link; a link is downloaded by the queue worker.
            $marker = 'upload:'.Str::uuid()->toString();
            if ($upload !== null) {
                $input['image_url'] = $marker;
            }
            $wine = Wine::query()->create($this->attributes($input));
            if ($upload !== null) {
                WineImage::query()->create(['wine_id' => $wine->id, 'source_url' => $marker] + $upload);
            } else {
                $this->queuePhoto($wine->id, $input);
            }

            return Wine::queryForApi()->findOrFail($wine->id);
        });
    }

    /**
     * @param  array<string, mixed>  $input  validated with WineInput::rules(false), or WineInput::verdictRules()
     */
    public function update(Wine $wine, array $input): Wine
    {
        $attributes = $this->attributes($input);
        // The verdict has a moment: it feeds "recently rated" and keeps an old judgement from looking fresh.
        if (array_key_exists('verdict', $attributes)) {
            $attributes['rated_at'] = $attributes['verdict'] === null ? null : now();
        }
        $wine->fill($attributes)->save();
        $this->queuePhoto($wine->id, $input);

        return Wine::queryForApi()->findOrFail($wine->id);
    }

    /**
     * Puts an uploaded photo on an existing wine, replacing the old one.
     *
     * @param  array{mime: string, width: int, height: int, size: int, content: string}  $upload  a clean photo from ReportImage
     */
    public function replacePhoto(Wine $wine, array $upload): Wine
    {
        return DB::transaction(function () use ($wine, $upload): Wine {
            $marker = 'upload:'.Str::uuid()->toString();
            $wine->forceFill(['image_url' => $marker, 'image_error' => null])->save();
            WineImage::query()->updateOrCreate(['wine_id' => $wine->id], ['source_url' => $marker] + $upload);

            return Wine::queryForApi()->findOrFail($wine->id);
        });
    }

    /**
     * A new link starts the download in the queue worker, the only part with outgoing network (ADR 0067).
     *
     * @param  array<string, mixed>  $input
     */
    private function queuePhoto(string $id, array $input): void
    {
        if (isset($input['image_url']) && is_string($input['image_url'])) {
            FetchWineImageJob::dispatch($id, $input['image_url'])->afterCommit();
        }
    }

    /** Takes one bottle out of the cellar; false when there was none left. Atomic, so two taps never go below zero. */
    public function openBottle(Wine $wine): bool
    {
        return DB::table('wines')->where('id', $wine->id)->where('bottles', '>', 0)->decrement('bottles', 1, ['updated_at' => now()]) > 0;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function attributes(array $input): array
    {
        $attributes = array_intersect_key($input, array_flip(Wine::FILLABLE));
        // A new link clears the error of the last try.
        if (isset($attributes['image_url'])) {
            $attributes['image_error'] = null;
        }
        if (array_key_exists('alcohol_pct', $input)) {
            $attributes['alcohol_tenths'] = is_numeric($input['alcohol_pct']) ? (int) round((float) $input['alcohol_pct'] * 10) : null;
        }
        foreach (['grapes', 'aromas', 'sources', 'estimated', 'impressions'] as $list) {
            if (isset($attributes[$list]) && is_array($attributes[$list])) {
                $attributes[$list] = array_values($attributes[$list]);
            }
        }
        // Clearing the verdict also clears what hangs on it.
        if (array_key_exists('verdict', $input) && $input['verdict'] === null) {
            $attributes += ['would_rebuy' => null, 'impressions' => []];
        }

        return $attributes;
    }
}
