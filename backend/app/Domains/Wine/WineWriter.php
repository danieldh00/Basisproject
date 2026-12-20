<?php

namespace App\Domains\Wine;

use Illuminate\Support\Facades\DB;

/**
 * Creates and changes wines (ADR 0066). Lists (grapes, aromas, sources) are replaced as a whole; `alcohol_pct` is stored
 * in tenths of a percent.
 */
final class WineWriter
{
    /**
     * @param  array<string, mixed>  $input  validated with WineInput::rules(true)
     */
    public function create(array $input): Wine
    {
        $wine = Wine::query()->create($this->attributes($input));

        return Wine::queryForApi()->findOrFail($wine->id);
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

        return Wine::queryForApi()->findOrFail($wine->id);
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
