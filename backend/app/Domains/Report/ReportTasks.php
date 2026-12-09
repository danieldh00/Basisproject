<?php

namespace App\Domains\Report;

use App\Domains\Project\Task;
use App\Domains\Project\TaskStatus;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Every report is a card on its project's task board (ADR 0033): one task with report_id, titled "TAK-0002 · titel".
 * The card's status follows the report: akkoord → te doen, vraag open → wacht, in bouw and PR open → bezig, klaar and
 * afgewezen → afgerond. Callers hold the report's row lock (and for a new report the project's), so this never races.
 */
final class ReportTasks
{
    /** Creates the card of a new report at the end of the board. */
    public function createFor(Report $report): void
    {
        if (Task::query()->where('project_id', $report->project_id)->count() >= Task::MAX_PER_PROJECT) {
            throw new ReportException('too_many_tasks', ['max' => Task::MAX_PER_PROJECT]);
        }
        $task = new Task(['title' => self::title($report)]);
        $task->project_id = $report->project_id;
        $task->report_id = $report->id;
        $task->section_id = null;
        $task->description = null;
        $task->position = Task::nextPosition($report->project_id);
        self::statusOf($report->status)->applyTo($task);
        $task->save();
    }

    /** Moves the card to the column of the report's current status (a report without card is left alone). */
    public function follow(Report $report): void
    {
        $task = Task::query()->select(['id', 'stage', 'done_at', 'updated_at'])->where('report_id', $report->id)->first();
        if ($task === null) {
            return;
        }
        self::statusOf($report->status)->applyTo($task);
        if ($task->isDirty()) {
            $task->save();
        }
    }

    /**
     * What a board shows on the cards of reports: code, status, who has to act and the reporter, keyed by report id.
     * One query for the reports and one for the reporters' names, however many cards (ADR 0033).
     *
     * @param  Collection<int, Task>  $tasks
     * @return array<string, array{id: string, code: string, status: string, waiting_on: string|null, reporter: string|null, mine: bool}>
     */
    public function cardsFor(User $viewer, Collection $tasks): array
    {
        $ids = $tasks->pluck('report_id')->filter()->values();
        if ($ids->isEmpty()) {
            return [];
        }
        $reports = Report::query()->select(['id', 'number', 'reporter_id', 'status'])->whereIn('id', $ids)->get();
        $names = User::query()->whereIn('id', $reports->pluck('reporter_id')->filter()->unique()->values())->pluck('name', 'id');
        $cards = [];
        foreach ($reports as $report) {
            $name = $report->reporter_id === null ? null : ($names[$report->reporter_id] ?? null);
            $cards[$report->id] = [
                'id' => $report->id,
                'code' => $report->code,
                'status' => $report->status->label(),
                'waiting_on' => Reports::waitingOn($report, $viewer),
                'reporter' => is_string($name) ? $name : null,
                'mine' => $report->reporter_id === $viewer->id,
            ];
        }

        return $cards;
    }

    /** Id of the report's card, for a link to it on the board. */
    public function taskIdOf(Report $report): ?string
    {
        $id = Task::query()->where('report_id', $report->id)->value('id');

        return is_string($id) ? $id : null;
    }

    /** The card's status for a report status. */
    public static function statusOf(ReportStatus $status): TaskStatus
    {
        return match ($status) {
            ReportStatus::Accepted => TaskStatus::Todo,
            ReportStatus::Question => TaskStatus::Waiting,
            ReportStatus::Building, ReportStatus::PrOpen => TaskStatus::Doing,
            ReportStatus::Done, ReportStatus::Rejected => TaskStatus::Done,
        };
    }

    public static function title(Report $report): string
    {
        return $report->code.' · '.$report->title;
    }
}
