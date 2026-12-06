<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Add a task at the end of the project's list.
 */
final class StoreTaskController
{
    public function __invoke(StoreTaskRequest $request, string $project): JsonResponse
    {
        $projectId = Project::findKeyForApi($project);
        if (Task::query()->where('project_id', $projectId)->count() >= Task::MAX_PER_PROJECT) {
            throw ValidationException::withMessages(['title' => __('tasks.limit', ['max' => Task::MAX_PER_PROJECT])]);
        }

        $task = new Task(['title' => $request->string('title')->trim()->value()]);
        $task->project_id = $projectId;
        $task->position = Task::nextPosition($projectId);
        $task->save();

        return new JsonResponse(['data' => TaskResource::make(Task::findForApi($projectId, $task->id))], 201);
    }
}
