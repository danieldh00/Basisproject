<?php

namespace App\Domains\Wine;

use Illuminate\Http\JsonResponse;

/** The wines in the cellar (ADR 0066). Optional filters: kind, in_stock. */
final class ListWinesController
{
    public function __invoke(ListWinesRequest $request, WineCatalog $catalog): JsonResponse
    {
        $kind = $request->validated('kind');

        return new JsonResponse(['data' => WineResource::collection($catalog->list(is_string($kind) ? WineKind::tryFrom($kind) : null, $request->boolean('in_stock')))]);
    }
}
