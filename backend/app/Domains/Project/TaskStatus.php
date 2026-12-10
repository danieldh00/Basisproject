<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;

/**
 * Status of a task on the task board (ADR 0031), independent of the project status. Done is stored as done_at;
 * the other three are the column `stage` of an open task. Labels are Dutch in the SPA.
 */
enum TaskStatus: string
{
    case Todo = 'todo';
    case Doing = 'doing';
    case Waiting = 'waiting';
    case Done = 'done';

    /** The status as the API shows it. */
    public static function of(Task $task): self
    {
        return $task->done_at !== null ? self::Done : (self::tryFrom($task->stage) ?? self::Todo);
    }

    /**
     * Applies this status: done sets done_at (keeping an earlier time), an open status clears done_at and sets stage.
     * Marking a task done resets its stage, so reopening it later starts again at "te doen". A reopened task comes back
     * from the archive (ADR 0039).
     */
    public function applyTo(Task $task): void
    {
        if ($this === self::Done) {
            $task->done_at ??= CarbonImmutable::now();
            $task->stage = self::Todo->value;

            return;
        }
        $task->done_at = null;
        $task->archived_at = null;
        $task->stage = $this->value;
    }
}
