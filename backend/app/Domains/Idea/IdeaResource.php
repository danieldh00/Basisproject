<?php

namespace App\Domains\Idea;

/**
 * The API shape of an idea. Explicit fields only; times as ISO 8601 in UTC.
 */
final class IdeaResource
{
    /**
     * @return array{id: string, code: string, title: string, description: string|null, status: string, project: array{id: string, code: string, name: string}|null, converted_at: string|null, archived_at: string|null, created_at: string, updated_at: string}
     */
    public static function make(Idea $idea): array
    {
        $project = $idea->project;

        return [
            'id' => $idea->id,
            'code' => $idea->code,
            'title' => $idea->title,
            'description' => $idea->description,
            'status' => $idea->status->value,
            'project' => $project === null ? null : ['id' => $project->id, 'code' => $project->code, 'name' => $project->name],
            'converted_at' => $idea->converted_at?->utc()->toIso8601ZuluString(),
            'archived_at' => $idea->archived_at?->utc()->toIso8601ZuluString(),
            'created_at' => $idea->created_at->utc()->toIso8601ZuluString(),
            'updated_at' => $idea->updated_at->utc()->toIso8601ZuluString(),
        ];
    }
}
