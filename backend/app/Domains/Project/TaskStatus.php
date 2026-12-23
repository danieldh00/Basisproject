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
        } else {
            $task->done_at = null;
            $task->archived_at = null;
            $task->stage = $this->value;
        }
        self::syncReportStatus($task);
    }

    /** The report status a task gets when its board status is set by hand and it has no finer one yet (ADR 0057). */
    public function defaultReportStatus(): string
    {
        return match ($this) {
            self::Todo => 'accepted',
            self::Doing => 'building',
            self::Waiting => 'question',
            self::Done => 'done',
        };
    }

    /** The board status a report status shows as: vraag open waits, in bouw and PR open are busy, klaar and afgewezen are done. */
    public static function fromReportStatus(?string $status): self
    {
        return match ($status) {
            'question', 'testing' => self::Waiting,
            'building', 'pr_open' => self::Doing,
            'done', 'rejected' => self::Done,
            default => self::Todo,
        };
    }

    /**
     * Keeps the report status in step with stage and done_at: a status that already shows as the task's board status
     * stays (a "PR open" task that moves within "bezig" keeps it); any other becomes the default of the board status.
     * Every writer of stage or done_at calls this, so the two never diverge (ADR 0057).
     */
    public static function syncReportStatus(Task $task): void
    {
        $board = self::of($task);
        $current = is_string($task->status) ? $task->status : null;
        if ($current === null || self::fromReportStatus($current) !== $board) {
            $task->status = $board->defaultReportStatus();
            // An approval belongs to the build that was tested (ADR 0074): only finishing keeps it.
            if ($task->status !== 'done') {
                $task->approved_by = null;
                $task->approved_at = null;
                $task->approved_via = null;
                $task->approval_comment_id = null;
            }
        }
    }
}
