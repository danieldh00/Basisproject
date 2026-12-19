<?php

namespace App\Domains\Recipe;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Takes a recipe out of the lists (soft); recipes are never deleted through the API (ADR 0054).
 */
final class ArchiveRecipeController
{
    public function __invoke(string $recipe): JsonResponse
    {
        $model = Recipe::queryForApi()->findOrFail($recipe);
        $model->archived_at ??= CarbonImmutable::now();
        $model->save();

        return new JsonResponse(['data' => RecipeResource::summary($model)]);
    }
}
