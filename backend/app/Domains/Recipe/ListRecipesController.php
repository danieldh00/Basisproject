<?php

namespace App\Domains\Recipe;

use Illuminate\Http\JsonResponse;

/**
 * Recipes without their ingredients and steps, grouped by the client (ADR 0054). Optional filter: appliance.
 */
final class ListRecipesController
{
    public function __invoke(ListRecipesRequest $request, RecipeCatalog $catalog): JsonResponse
    {
        $appliance = $request->validated('appliance');

        return new JsonResponse(['data' => RecipeResource::collection($catalog->list(is_string($appliance) ? Appliance::tryFrom($appliance) : null))]);
    }
}
