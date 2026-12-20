<?php

namespace App\Domains\Wine;

use Illuminate\Validation\Rule;

/**
 * The validation rules for a wine, shared by the MCP tools and the app (ADR 0066). Claude writes the wine and its taste
 * profile; the owner's verdict has its own rules (`verdictRules`) because the app writes that one.
 */
final class WineInput
{
    /** Fields that Claude may have estimated instead of found: the app shows "geschat" next to them. */
    public const array ESTIMATABLE = ['vintage', 'grapes', 'alcohol_pct', 'drink_from', 'drink_until', 'serving_temp_c', 'price_cents', 'body', 'acidity', 'tannin', 'sweetness', 'oak', 'fruit'];

    /**
     * @return array<string, mixed>
     */
    public static function rules(bool $create): array
    {
        $required = $create ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:200'],
            'producer' => ['sometimes', 'nullable', 'string', 'max:200'],
            'vintage' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:2100'],
            'kind' => [$required, Rule::enum(WineKind::class)],
            'grapes' => ['sometimes', 'array', 'max:12'],
            'grapes.*' => ['string', 'max:60'],
            'region' => ['sometimes', 'nullable', 'string', 'max:120'],
            'country' => ['sometimes', 'nullable', 'string', 'max:80'],
            'alcohol_pct' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:25'],
            'bottles' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'location' => ['sometimes', 'nullable', 'string', 'max:100'],
            'drink_from' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:2200'],
            'drink_until' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:2200'],
            'serving_temp_c' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:30'],
            'price_cents' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'body' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'acidity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'tannin' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'sweetness' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'oak' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'fruit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'aromas' => ['sometimes', 'array', 'max:12'],
            'aromas.*' => ['string', 'max:40'],
            'pairs_with' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'tasting_notes' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'sources' => ['sometimes', 'array', 'max:10'],
            'sources.*' => ['string', 'max:1000', 'url:https'],
            'estimated' => ['sometimes', 'array', 'max:20'],
            'estimated.*' => [Rule::in(self::ESTIMATABLE)],
            'image_url' => ['sometimes', 'string', 'max:1000', 'url:https', 'regex:#^https://[^\s/@]+(:443)?(/\S*)?$#i'],
        ];
    }

    /**
     * The owner's own judgement, written from the app and over MCP.
     *
     * @return array<string, mixed>
     */
    public static function verdictRules(): array
    {
        return [
            'verdict' => ['required', Rule::enum(Verdict::class)],
            'would_rebuy' => ['sometimes', 'nullable', 'boolean'],
            'impressions' => ['sometimes', 'array', 'max:9'],
            'impressions.*' => [Rule::in(Impression::values())],
        ];
    }
}
