<?php

namespace App\Domains\Project;

/**
 * The API shape of a task. Explicit fields only; times as ISO 8601 in UTC.
 */
final class TaskResource
{
    /**
     * @return array{id: string, title: string, done: bool, done_at: string|null, position: int, github_issue_number: int|null, created_at: string, updated_at: string}
     */
    public static function make(Task $task): array
    {
        return [
            'id' => $task->id,
            'title' => $task->title,
            'done' => $task->done_at !== null,
            'done_at' => $task->done_at?->utc()->toIso8601ZuluString(),
            'position' => $task->position,
            'github_issue_number' => $task->github_issue_number,
            'created_at' => $task->created_at->utc()->toIso8601ZuluString(),
            'updated_at' => $task->updated_at->utc()->toIso8601ZuluString(),
        ];
    }
}
