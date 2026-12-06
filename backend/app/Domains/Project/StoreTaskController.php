<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Add a task at the end of the project's list.
 */
final class StoreTaskController
{
    public function __invoke(StoreTaskRequest $request, string $project): JsonResponse
    {
        $projectId = Project::findKeyForApi($project);
        $title = $request->string('title')->trim()->value();

        // Same project-row lock as GithubIssueSync::apply(), so the limit and positions stay consistent.
        $taskId = DB::transaction(function () use ($projectId, $title): string {
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->value('id');
            if (Task::query()->where('project_id', $projectId)->count() >= Task::MAX_PER_PROJECT) {
                throw ValidationException::withMessages(['title' => __('tasks.limit', ['max' => Task::MAX_PER_PROJECT])]);
            }

            $task = new Task(['title' => $title]);
            $task->project_id = $projectId;
            $task->position = Task::nextPosition($projectId);
            $task->save();

            return $task->id;
        });

        return new JsonResponse(['data' => TaskResource::make(Task::findForApi($projectId, $taskId))], 201);
    }
}
