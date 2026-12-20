<?php

namespace App\Domains\Wine;

use Illuminate\Http\JsonResponse;

/** "Fles openen": takes one bottle out of the cellar (ADR 0066). 422 when none is left. */
final class OpenBottleController
{
    public function __invoke(string $wine, WineCatalog $catalog, WineWriter $writer): JsonResponse
    {
        $found = $catalog->find($wine);
        if (! $writer->openBottle($found)) {
            return new JsonResponse(['message' => __('wines.no_bottles'), 'code' => 'no_bottles'], 422);
        }

        return new JsonResponse(['data' => WineResource::one($catalog->find($wine))]);
    }
}
