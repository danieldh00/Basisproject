<?php

namespace App\Domains\Project;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Add a task at the end of the project's list or of a section, optionally with a body and a board status. A task added by a member is audited with the member as actor
 * (ADR 0026), so it can be told apart from the owner's own tasks.
 */
final class StoreTaskController
{
    public function __invoke(StoreTaskRequest $request, string $project, ProjectWork $work, AuditLog $audit): JsonResponse
    {
        $projectId = Project::findKeyForApi($project);
        $title = $request->string('title')->trim()->value();
        $sectionId = $request->filled('section_id') ? strtolower($request->string('section_id')->value()) : null;
        $description = $request->filled('description') ? $request->string('description')->trim()->value() : null;
        $status = $request->enum('status', TaskStatus::class) ?? TaskStatus::Todo;
        $user = $request->user();
        // One transaction: a member's task never exists without its audit row.
        $task = DB::transaction(function () use ($work, $audit, $projectId, $title, $sectionId, $description, $status, $user) {
            $task = $work->addTask($projectId, $title, $sectionId, $description === '' ? null : $description, $status);
            if ($user instanceof User && ! $user->isOwner()) {
                $audit->record('tasks.created_by_member', $user->id, ['project' => $projectId]);
            }

            return $task;
        });

        return new JsonResponse(['data' => $task], 201);
    }
}
