<?php

namespace App\Domains\Recipe;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Recipes without their ingredients and steps, grouped by the client (ADR 0054). Optional filter: appliance.
 */
final class ListRecipesController
{
    public function __invoke(Request $request, RecipeCatalog $catalog): JsonResponse
    {
        $input = $request->validate(['appliance' => ['sometimes', Rule::enum(Appliance::class)]]);
        $appliance = Appliance::tryFrom(is_string($input['appliance'] ?? null) ? $input['appliance'] : '');

        return new JsonResponse(['data' => RecipeResource::collection($catalog->list($appliance))]);
    }
}
