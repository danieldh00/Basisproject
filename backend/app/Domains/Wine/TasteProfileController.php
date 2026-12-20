<?php

namespace App\Domains\Wine;

use Illuminate\Http\JsonResponse;

/** "Mijn smaak" (ADR 0066): what the liked and disliked wines say about the owner's taste. */
final class TasteProfileController
{
    public function __invoke(WineCatalog $catalog, TasteProfile $profile): JsonResponse
    {
        return new JsonResponse(['data' => $profile->build($catalog->rated())]);
    }
}
