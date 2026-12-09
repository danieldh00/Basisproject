<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

/**
 * The tasks of a project in list order, with its sections (ADR 0031).
 */
final class ListTasksController
{
    public function __invoke(string $project): JsonResponse
    {
        $projectId = Project::findKeyForApi($project);
        $tasks = Task::forProject($projectId)->limit(Task::MAX_PER_PROJECT)->get();
        $sections = TaskSection::forProject($projectId)->limit(TaskSection::MAX_PER_PROJECT)->get();

        return new JsonResponse([
            'data' => $tasks->map(TaskResource::make(...))->all(),
            'sections' => $sections->map(TaskSectionResource::make(...))->all(),
        ]);
    }
}
