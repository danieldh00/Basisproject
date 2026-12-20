<?php

namespace App\Domains\Wine;

use Illuminate\Http\JsonResponse;

/** Saves the owner's verdict on a wine: liked, ok or disliked, optionally "would buy again" and plain words (ADR 0066). */
final class RateWineController
{
    public function __invoke(string $wine, RateWineRequest $request, WineCatalog $catalog, WineWriter $writer): JsonResponse
    {
        /** @var array<string, mixed> $input */
        $input = $request->validated();
        $updated = $writer->update($catalog->find($wine), $input);

        return new JsonResponse(['data' => WineResource::one($updated)]);
    }
}
