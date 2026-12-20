<?php

namespace App\Domains\Wine;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Mijn smaak" (ADR 0066): what the liked and disliked wines say about the owner's taste. */
final class TasteProfileController
{
    public function __invoke(Request $request, WineCatalog $catalog, TasteProfile $profile): JsonResponse
    {
        $quiz = WineQuiz::forUser($request->user()?->getAuthIdentifier());

        return new JsonResponse(['data' => $profile->build($catalog->rated()) + ['quiz' => $quiz === null ? null : TasteQuiz::result($quiz->answers)]]);
    }
}
