<?php

namespace App\Domains\Wine;

use Illuminate\Http\JsonResponse;

/** The recipes that fit a wine, best first (ADR 0066). */
final class RecipesForWineController
{
    public function __invoke(string $wine, PairingFinder $finder): JsonResponse
    {
        return new JsonResponse(['data' => $finder->recipesFor($wine)]);
    }
}
