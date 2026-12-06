<?php

namespace App\Domains\Project;

/**
 * The API shape of a project. Explicit fields only; times as ISO 8601 in UTC.
 */
final class ProjectResource
{
    /**
     * @return array{id: string, code: string, name: string, description: string|null, status: string, priority: string, progress: int, archived_at: string|null, created_at: string, updated_at: string}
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
            'progress' => $project->progress,
            'archived_at' => $project->archived_at?->utc()->toIso8601ZuluString(),
            'created_at' => $project->created_at->utc()->toIso8601ZuluString(),
            'updated_at' => $project->updated_at->utc()->toIso8601ZuluString(),
        ];
    }
}
