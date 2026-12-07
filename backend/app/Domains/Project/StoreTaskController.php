<?php

namespace App\Domains\Project;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Add a task at the end of the project's list. A task added by a member is audited with the member as actor
 * (ADR 0026), so it can be told apart from the owner's own tasks.
 */
final class StoreTaskController
{
    public function __invoke(StoreTaskRequest $request, string $project, ProjectWork $work, AuditLog $audit): JsonResponse
    {
        $projectId = Project::findKeyForApi($project);
        $task = $work->addTask($projectId, $request->string('title')->trim()->value());
        $user = $request->user();
        if ($user instanceof User && ! $user->isOwner()) {
            $audit->record('tasks.created_by_member', $user->id, ['project' => $projectId]);
        }

        return new JsonResponse(['data' => $task], 201);
    }
}
