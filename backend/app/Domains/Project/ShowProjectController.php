<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

final class ShowProjectController
{
    public function __invoke(string $project): JsonResponse
    {
        return new JsonResponse(['data' => ProjectResource::make(Project::findForApi($project))]);
    }
}
