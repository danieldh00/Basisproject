<?php

namespace App\Domains\Wine;

use Illuminate\Support\Collection;

/**
 * The JSON shape of a wine, for the PWA and the MCP tools (ADR 0066).
 */
final class WineResource
{
    /**
     * @return array<string, mixed>
     */
    public static function one(Wine $wine): array
    {
        return [
            'id' => $wine->id,
            'name' => $wine->name,
            'producer' => $wine->producer,
            'vintage' => $wine->vintage,
            'kind' => $wine->kind->value,
            'grapes' => $wine->grapes,
            'region' => $wine->region,
            'country' => $wine->country,
            'alcohol_pct' => $wine->alcohol_tenths === null ? null : $wine->alcohol_tenths / 10,
            'bottles' => $wine->bottles,
            'location' => $wine->location,
            'drink_from' => $wine->drink_from,
            'drink_until' => $wine->drink_until,
            'drink_status' => self::drinkStatus($wine),
            'serving_temp_c' => $wine->serving_temp_c,
            'price_cents' => $wine->price_cents,
            'body' => $wine->body,
            'acidity' => $wine->acidity,
            'tannin' => $wine->tannin,
            'sweetness' => $wine->sweetness,
            'oak' => $wine->oak,
            'fruit' => $wine->fruit,
            'aromas' => $wine->aromas,
            'pairs_with' => $wine->pairs_with,
            'tasting_notes' => $wine->tasting_notes,
            'notes' => $wine->notes,
            'sources' => $wine->sources,
            'estimated' => $wine->estimated,
            'verdict' => $wine->verdict?->value,
            'would_rebuy' => $wine->would_rebuy,
            'impressions' => $wine->impressions,
            'rated_at' => $wine->rated_at?->toIso8601ZuluString(),
            'image' => ['status' => self::imageStatus($wine), 'source_url' => $wine->image_url, 'error' => $wine->image_error],
            'archived_at' => $wine->archived_at?->toIso8601ZuluString(),
            'created_at' => $wine->created_at->toIso8601ZuluString(),
            'updated_at' => $wine->updated_at->toIso8601ZuluString(),
        ];
    }

    /**
     * @param  Collection<int, Wine>  $wines
     * @return list<array<string, mixed>>
     */
    public static function collection(Collection $wines): array
    {
        return array_values($wines->map(static fn (Wine $wine): array => self::one($wine))->all());
    }

    /** ready: stored copy; pending: waiting for the worker; failed: see error; none: no link. */
    private static function imageStatus(Wine $wine): string
    {
        if ((bool) $wine->getAttribute('has_image') && $wine->image_error === null) {
            return 'ready';
        }

        return $wine->image_error !== null ? 'failed' : ($wine->image_url !== null ? 'pending' : 'none');
    }

    /** wait: not yet; now: in its window; past: over the hill; null: no window known. */
    private static function drinkStatus(Wine $wine): ?string
    {
        if ($wine->drink_from === null && $wine->drink_until === null) {
            return null;
        }
        $year = now()->year;
        if ($wine->drink_from !== null && $year < $wine->drink_from) {
            return 'wait';
        }

        return $wine->drink_until !== null && $year > $wine->drink_until ? 'past' : 'now';
    }
}
