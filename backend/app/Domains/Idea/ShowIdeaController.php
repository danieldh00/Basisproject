<?php

namespace App\Domains\Idea;

use Illuminate\Http\JsonResponse;

final class ShowIdeaController
{
    public function __invoke(string $idea): JsonResponse
    {
        return new JsonResponse(['data' => IdeaResource::make(Idea::findForApi($idea))]);
    }
}
