<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

final class StoreProjectController
{
    public function __invoke(StoreProjectRequest $request): JsonResponse
    {
        $project = Project::query()->create($request->validated());

        // `number` is filled by the database (identity column).
        return new JsonResponse(['data' => ProjectResource::make(Project::findForApi($project->id))], 201);
    }
}
