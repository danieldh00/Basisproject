<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Finished tasks leave the board (ADR 0039). Archiving only hides a done task; it keeps its history, still counts in
 * the project's progress and can be put back. A task done for more than a day is archived by the hourly job.
 */
final class TaskArchive
{
    /** Archives one done task of the project; an open task is refused (it would vanish unfinished). */
    public function archive(string $projectId, string $taskId): Task
    {
        $task = Task::findForApi($projectId, $taskId);
        if ($task->done_at === null) {
            throw ValidationException::withMessages(['task' => __('tasks.archive_open')]);
        }
        $task->archived_at ??= CarbonImmutable::now();
        $task->save();

        return $task;
    }

    /**
     * Puts an archived task back on the board, still done. Restoring touches updated_at, so the hourly job leaves it
     * on the board for another day.
     */
    public function restore(string $projectId, string $taskId): Task
    {
        $task = Task::findForApi($projectId, $taskId);
        $task->archived_at = null;
        $task->touch();

        return $task;
    }

    /** Archives every done task on the board of a project ("Alle afgeronde archiveren"); returns how many. */
    public function archiveDone(string $projectId): int
    {
        $now = CarbonImmutable::now();

        return Task::query()->where('project_id', $projectId)->whereNotNull('done_at')->whereNull('archived_at')
            ->update(['archived_at' => $now, 'updated_at' => $now]);
    }

    /**
     * The hourly job: archives tasks done and untouched for ARCHIVE_AFTER_HOURS. Untouched, because a task just put
     * back from the archive must not disappear again within the hour. One statement for every project.
     */
    public function archiveStale(): int
    {
        $now = CarbonImmutable::now();
        $before = $now->subHours(Task::ARCHIVE_AFTER_HOURS);

        return Task::query()->whereNull('archived_at')
            ->where('done_at', '<', $before)->where('updated_at', '<', $before)
            ->update(['archived_at' => $now, 'updated_at' => $now]);
    }

    /**
     * Archived tasks of a project, most recently done first (at most ARCHIVE_LIST_LIMIT).
     *
     * @return list<array<string, mixed>> the TaskResource shape
     */
    public function list(string $projectId): array
    {
        $tasks = Task::query()->select(Task::COLUMNS)->where('project_id', $projectId)->whereNotNull('archived_at')
            ->orderByDesc('done_at')->orderBy('id')->limit(Task::ARCHIVE_LIST_LIMIT)->get();

        return array_values($tasks->map(TaskResource::make(...))->all());
    }
}
