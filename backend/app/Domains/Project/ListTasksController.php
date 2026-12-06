<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

final class ListTasksController
{
    public function __invoke(string $project): JsonResponse
    {
        $tasks = Task::forProject(Project::findKeyForApi($project))->limit(Task::MAX_PER_PROJECT)->get();

        return new JsonResponse(['data' => $tasks->map(TaskResource::make(...))->all()]);
    }
}
