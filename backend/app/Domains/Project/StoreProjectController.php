<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

final class StoreProjectController
{
    public function __invoke(StoreProjectRequest $request, ProjectWork $work): JsonResponse
    {
        return new JsonResponse(['data' => $work->create($request->validated())], 201);
    }
}
