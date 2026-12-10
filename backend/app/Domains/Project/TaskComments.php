<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The conversation per task (ADR 0037): a builder asks or reports progress, the owner answers. Other domains (the MCP
 * tools) and the task controllers use this service. A report card has its conversation at the report (ADR 0033), so
 * comments on it are refused here.
 */
final class TaskComments
{
    /** How many lines one answer holds; the newest are kept. */
    public const int LIST_LIMIT = 100;

    /**
     * The newest comments of a task, oldest first, with the author's name. Throws ModelNotFoundException for a task
     * outside the project.
     *
     * @return list<array{id: string, author: string|null, via: string, body: string, created_at: string}>
     */
    public function list(string $projectId, string $taskId, int $limit = self::LIST_LIMIT): array
    {
        $task = Task::query()->select(['id'])->where('project_id', $projectId)->findOrFail($taskId);

        return $this->listOf($task->id, $limit);
    }

    /**
     * The newest comments of a task the caller already found within its project, oldest first.
     *
     * @return list<array{id: string, author: string|null, via: string, body: string, created_at: string}>
     */
    public function listOf(string $taskId, int $limit = self::LIST_LIMIT): array
    {
        $rows = DB::table('project_task_comments as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->select(['c.id', 'c.body', 'c.via', 'c.created_at', 'u.name as author'])
            ->where('c.task_id', $taskId)
            ->orderByDesc('c.created_at')
            ->orderByDesc('c.id')
            ->limit($limit)
            ->get();

        $comments = [];
        foreach ($rows->reverse() as $row) {
            /** @var object{id: string, body: string, via: string, created_at: string, author: string|null} $row */
            $comments[] = [
                'id' => $row->id,
                'author' => $row->author,
                'via' => $row->via,
                'body' => $row->body,
                'created_at' => CarbonImmutable::parse($row->created_at)->utc()->toIso8601ZuluString(),
            ];
        }

        return $comments;
    }

    /**
     * Adds a comment and raises the task's comment count in one transaction, under the task-row lock so the cap holds.
     * Refused (ValidationException) for a report card and for a full task; ModelNotFoundException for an unknown task.
     *
     * @param  'mcp'|'dashboard'  $via
     * @return array{id: string, author: string|null, via: string, body: string, created_at: string}
     */
    public function add(string $projectId, string $taskId, string $userId, string $body, string $via): array
    {
        $comment = DB::transaction(function () use ($projectId, $taskId, $userId, $body, $via): TaskComment {
            $task = Task::query()->select(['id', 'report_id', 'comment_count'])->where('project_id', $projectId)
                ->lockForUpdate()->findOrFail($taskId);
            if ($task->report_id !== null) {
                throw ValidationException::withMessages(['comment' => __('tasks.report_comments')]);
            }
            if ($task->comment_count >= TaskComment::MAX_PER_TASK) {
                throw ValidationException::withMessages(['comment' => __('tasks.comment_limit', ['max' => TaskComment::MAX_PER_TASK])]);
            }
            $comment = new TaskComment;
            $comment->task_id = $task->id;
            $comment->user_id = $userId;
            $comment->body = $body;
            $comment->via = $via;
            $comment->save();
            Task::query()->whereKey($task->id)->increment('comment_count');

            return $comment;
        });
        $author = DB::table('users')->where('id', $userId)->value('name');

        return [
            'id' => $comment->id,
            'author' => is_string($author) ? $author : null,
            'via' => $comment->via,
            'body' => $comment->body,
            'created_at' => $comment->created_at->utc()->toIso8601ZuluString(),
        ];
    }
}
