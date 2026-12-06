<?php

namespace App\Domains\Project;

use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Delete a task for good (ADR 0016: tasks are cheap, unlike projects which are archived).
 * Issue tasks cannot be deleted: they follow GitHub (ADR 0017).
 */
final class DestroyTaskController
{
    public function __invoke(string $project, string $task): Response
    {
        $model = Task::findForApi(Project::findKeyForApi($project), $task);
        if ($model->github_issue_number !== null) {
            throw ValidationException::withMessages(['task' => __('tasks.github_managed', ['number' => $model->github_issue_number])]);
        }
        $model->delete();

        return response()->noContent();
    }
}
