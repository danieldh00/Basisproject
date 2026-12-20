<?php

namespace App\Domains\Wine;

use Illuminate\Http\JsonResponse;

/** The wines in stock, best first, for one recipe (ADR 0066). */
final class WinesForRecipeController
{
    public function __invoke(string $recipe, PairingFinder $finder): JsonResponse
    {
        return new JsonResponse(['data' => $finder->winesFor($recipe)]);
    }
}
