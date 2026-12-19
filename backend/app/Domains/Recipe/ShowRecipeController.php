<?php

namespace App\Domains\Recipe;

use Illuminate\Http\JsonResponse;

final class ShowRecipeController
{
    public function __invoke(string $recipe): JsonResponse
    {
        return new JsonResponse(['data' => RecipeResource::detail(Recipe::findDetailed($recipe))]);
    }
}
