<?php

namespace App\Domains\Recipe;

use Closure;
use Illuminate\Validation\Rule;

/**
 * The validation rules for a recipe, shared by the MCP tools (the only way to write recipes, ADR 0054). Nested lists
 * are validated line by line so an error names the ingredient or step that is wrong.
 */
final class RecipeInput
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(bool $create): array
    {
        $required = $create ? 'required' : 'sometimes';

        return [
            'appliance' => [$required, Rule::enum(Appliance::class)],
            'title' => [$required, 'string', 'max:200'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'heat_source' => ['sometimes', 'nullable', Rule::enum(HeatSource::class)],
            'scale_by' => ['sometimes', Rule::in(['servings', 'weight'])],
            'scale_amount' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'scale_label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'total_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:20000'],
            'temperature_c' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            // A photo of the dish is mandatory for a new recipe (Daniël 2026-12-19); the queue worker downloads it (ADR 0061).
            'image_url' => [$required, 'string', 'max:1000', 'url:https', 'regex:#^https://[^\s/@]+(:443)?(/\S*)?$#i'],
            // What the dish asks of a wine, for the wine-with-meal match (ADR 0066). Send null to remove it.
            'pairing' => ['sometimes', 'nullable', 'array'],
            'pairing.richness' => ['required_with:pairing', 'integer', 'min:1', 'max:5'],
            'pairing.acidity' => ['required_with:pairing', 'integer', 'min:1', 'max:5'],
            'pairing.spice' => ['sometimes', 'integer', 'min:0', 'max:5'],
            'pairing.sweetness' => ['sometimes', 'integer', 'min:0', 'max:5'],
            'pairing.protein' => ['required_with:pairing', Rule::in(RecipePairing::PROTEINS)],
            'pairing.hint' => ['sometimes', 'nullable', 'string', 'max:300'],
            'ingredients' => [$create ? 'required' : 'sometimes', 'array', 'min:1', 'max:100'],
            'ingredients.*.name' => ['required', 'string', 'max:200'],
            'ingredients.*.quantity' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'ingredients.*.unit' => ['sometimes', 'nullable', 'string', 'max:20'],
            'ingredients.*.scales' => ['sometimes', 'boolean'],
            'ingredients.*.note' => ['sometimes', 'nullable', 'string', 'max:200'],
            'ingredients.*.step' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'steps' => [$create ? 'required' : 'sometimes', 'array', 'min:1', 'max:100'],
            'steps.*.body' => ['required', 'string', 'max:3000'],
            'steps.*.timer_seconds' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:604800'],
            'steps.*.timer_scales' => ['sometimes', 'boolean'],
            'steps.*.heat_level' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:9'],
            'steps.*.temperature_c' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000'],
            'steps.*.done_when' => ['sometimes', 'nullable', 'string', 'max:300'],
            'steps.*.illustration_svg' => ['sometimes', 'nullable', 'string', self::safeSvg(...)],
        ];
    }

    /** Fails when the drawing cannot be cleaned (not an SVG with a viewBox, too big, or unusable). */
    private static function safeSvg(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && trim($value) !== '' && SvgSanitizer::clean($value) === null) {
            $fail('The :attribute must be a plain SVG drawing with a viewBox, at most '.SvgSanitizer::MAX_LENGTH.' characters, without scripts, links or styles.');
        }
    }
}
