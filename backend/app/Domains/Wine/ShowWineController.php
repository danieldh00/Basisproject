<?php

namespace App\Domains\Wine;

use Illuminate\Http\JsonResponse;

final class ShowWineController
{
    public function __invoke(string $wine, WineCatalog $catalog): JsonResponse
    {
        return new JsonResponse(['data' => WineResource::one($catalog->find($wine))]);
    }
}
