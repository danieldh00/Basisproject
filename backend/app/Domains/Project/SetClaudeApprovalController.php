<?php

namespace App\Domains\Project;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Switches "Claude mag goedkeuren via MCP" for one project (ADR 0094). A route of its own, so neither the project form nor
 * update-project over MCP can change it along the way.
 */
final class SetClaudeApprovalController
{
    public function __invoke(SetClaudeApprovalRequest $request, string $project, AuditLog $audit): JsonResponse
    {
        $model = Project::findForApi($project);
        $enabled = $request->boolean('enabled');
        if ($model->claude_may_approve !== $enabled) {
            $userId = $request->user()?->getAuthIdentifier();
            DB::transaction(function () use ($model, $enabled, $userId, $audit): void {
                $model->claude_may_approve = $enabled;
                $model->save();
                $audit->record('project.claude_approval_changed', is_string($userId) ? $userId : null, ['project' => $model->id, 'enabled' => $enabled]);
            });
        }

        return new JsonResponse(['data' => ProjectResource::make($model)]);
    }
}
