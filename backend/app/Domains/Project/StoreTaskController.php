<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

/**
 * Add a task at the end of the project's list.
 */
final class StoreTaskController
{
    public function __invoke(StoreTaskRequest $request, string $project, ProjectWork $work): JsonResponse
    {
        $task = $work->addTask(Project::findKeyForApi($project), $request->string('title')->trim()->value());

        return new JsonResponse(['data' => $task], 201);
    }
}
