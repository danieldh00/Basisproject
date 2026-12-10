<?php

namespace App\Domains\Project;

/**
 * The API shape of a task. Explicit fields only; times as ISO 8601 in UTC.
 */
final class TaskResource
{
    /**
     * @return array{id: string, section_id: string|null, title: string, description: string|null, status: string, done: bool, done_at: string|null, position: int, github_issue_number: int|null, report_id: string|null, pr_number: int|null, pr_url: string|null, comment_count: int, archived_at: string|null, created_at: string, updated_at: string}
     */
    public static function make(Task $task): array
    {
        return [
            'id' => $task->id,
            'section_id' => $task->section_id,
            'title' => $task->title,
            'description' => $task->description,
            'status' => TaskStatus::of($task)->value,
            'done' => $task->done_at !== null,
            'done_at' => $task->done_at?->utc()->toIso8601ZuluString(),
            'position' => $task->position,
            'github_issue_number' => $task->github_issue_number,
            'report_id' => $task->report_id,
            'pr_number' => $task->pr_number,
            'pr_url' => $task->pr_url,
            'comment_count' => $task->comment_count,
            'archived_at' => $task->archived_at?->utc()->toIso8601ZuluString(),
            'created_at' => $task->created_at->utc()->toIso8601ZuluString(),
            'updated_at' => $task->updated_at->utc()->toIso8601ZuluString(),
        ];
    }
}
