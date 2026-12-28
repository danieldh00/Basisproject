<?php

namespace App\Domains\Project;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Delete a task for good (ADR 0016: tasks are cheap, unlike projects which are archived).
 * The conversation goes with it, so the audit log keeps which task it was.
 * Issue tasks and report cards cannot be deleted: they follow GitHub (ADR 0017) or their report (ADR 0033).
 */
final class DestroyTaskController
{
    public function __invoke(Request $request, AuditLog $audit, string $project, string $task): Response
    {
        $model = Task::findForApi(Project::findKeyForApi($project), $task);
        ProjectWork::refuseGithubTask($model, 'task');
        $model->delete();
        $user = $request->user();
        $audit->record('task.deleted', $user instanceof User ? $user->id : null, [
            'task' => sprintf('TAK-%04d', $model->number),
            'project_id' => $model->project_id,
            'comments' => $model->comment_count,
        ]);

        return response()->noContent();
    }
}
