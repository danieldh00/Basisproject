<?php

namespace App\Domains\Project;

use Illuminate\Http\Response;

/**
 * Delete a task for good (ADR 0016: tasks are cheap, unlike projects which are archived).
 * Issue tasks and report cards cannot be deleted: they follow GitHub (ADR 0017) or their report (ADR 0033).
 */
final class DestroyTaskController
{
    public function __invoke(string $project, string $task): Response
    {
        $model = Task::findForApi(Project::findKeyForApi($project), $task);
        ProjectWork::refuseGithubTask($model, 'task');
        $model->delete();

        return response()->noContent();
    }
}
