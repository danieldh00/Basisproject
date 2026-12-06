<?php

namespace App\Domains\Idea;

use Illuminate\Http\JsonResponse;

final class StoreIdeaController
{
    public function __invoke(StoreIdeaRequest $request): JsonResponse
    {
        $idea = Idea::query()->create($request->validated());

        // `number` is filled by the database (identity column).
        return new JsonResponse(['data' => IdeaResource::make(Idea::findForApi($idea->id))], 201);
    }
}
