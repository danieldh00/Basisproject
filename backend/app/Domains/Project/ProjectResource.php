<?php

namespace App\Domains\Project;

/**
 * The API shape of a project. Explicit fields only; times as ISO 8601 in UTC.
 * Expects a model loaded with Project::queryForApi() (task counts).
 */
final class ProjectResource
{
    /**
     * @return array{id: string, code: string, name: string, description: string|null, status: string, priority: string, progress: int, manual_progress: int, progress_from_tasks: bool, tasks_done: int, tasks_total: int, github_repo: string|null, github_synced_at: string|null, github_sync_attempted_at: string|null, github_sync_error: string|null, archived_at: string|null, created_at: string, updated_at: string}
     */
    public static function make(Project $project): array
    {
        return [
            'id' => $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'description' => $project->description,
            'status' => $project->status->value,
            'priority' => $project->priority->value,
            'progress' => $project->effectiveProgress(),
            'manual_progress' => $project->progress,
            'progress_from_tasks' => $project->tasks_count > 0,
            'tasks_done' => $project->tasks_done_count,
            'tasks_total' => $project->tasks_count,
            'github_repo' => $project->github_repo,
            'github_synced_at' => $project->github_synced_at?->utc()->toIso8601ZuluString(),
            'github_sync_attempted_at' => $project->github_sync_attempted_at?->utc()->toIso8601ZuluString(),
            'github_sync_error' => $project->github_sync_error?->value,
            'archived_at' => $project->archived_at?->utc()->toIso8601ZuluString(),
            'created_at' => $project->created_at->utc()->toIso8601ZuluString(),
            'updated_at' => $project->updated_at->utc()->toIso8601ZuluString(),
        ];
    }
}
