<?php

namespace App\Domains\Recipe;

use Illuminate\Support\Collection;

/**
 * The JSON shape of a recipe, for the SPA/PWA (ADR 0054) and the MCP tools. The list shape leaves out ingredients and
 * steps; the detail shape has them. Illustrations are sent as stored (already sanitized); `$drawings = false` (MCP
 * reads) replaces them by a `has_illustration` flag.
 */
final class RecipeResource
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Recipe $recipe): array
    {
        return [
            'id' => $recipe->id,
            'appliance' => $recipe->appliance->value,
            'title' => $recipe->title,
            'summary' => $recipe->summary,
            'heat_source' => $recipe->heat_source?->value,
            'scale_by' => $recipe->scale_by,
            'scale_amount' => $recipe->scale_amount,
            'scale_label' => $recipe->scale_label,
            'total_minutes' => $recipe->total_minutes,
            'temperature_c' => $recipe->temperature_c,
            'pairing' => $recipe->pairingProfile()?->toArray(),
            'archived_at' => $recipe->archived_at?->toIso8601ZuluString(),
            'has_image' => (bool) $recipe->getAttribute('has_image'),
            'created_at' => $recipe->created_at->toIso8601ZuluString(),
            'updated_at' => $recipe->updated_at->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Recipe $recipe, bool $drawings = true): array
    {
        return self::summary($recipe) + [
            'notes' => $recipe->notes,
            'image' => ['status' => self::imageStatus($recipe), 'source_url' => $recipe->image_url, 'error' => $recipe->image_error],
            'ingredients' => $recipe->ingredients->map(static fn (RecipeIngredient $line): array => [
                'name' => $line->name,
                'quantity' => $line->quantity === null ? null : (float) $line->quantity,
                'unit' => $line->unit,
                'scales' => $line->scales,
                'note' => $line->note,
                'step' => $line->step_position,
            ])->all(),
            'steps' => $recipe->steps->map(static fn (RecipeStep $step): array => [
                'position' => $step->position,
                'body' => $step->body,
                'timer_seconds' => $step->timer_seconds,
                'timer_scales' => $step->timer_scales,
                'heat_level' => $step->heat_level,
                'temperature_c' => $step->temperature_c,
                'done_when' => $step->done_when,
                ...($drawings ? ['illustration_svg' => $step->illustration_svg] : ['has_illustration' => $step->illustration_svg !== null]),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, Recipe>  $recipes
     * @return list<array<string, mixed>>
     */
    public static function collection(Collection $recipes): array
    {
        return array_values($recipes->map(static fn (Recipe $recipe): array => self::summary($recipe))->all());
    }

    /** ready: stored; failed: the last download failed (see `error`); pending: the worker has not finished yet; none: no link. */
    private static function imageStatus(Recipe $recipe): string
    {
        if ((bool) $recipe->getAttribute('has_image') && $recipe->image_error === null) {
            return 'ready';
        }

        return $recipe->image_error !== null ? 'failed' : ($recipe->image_url !== null ? 'pending' : 'none');
    }
}
