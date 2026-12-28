<?php

namespace App\Domains\Report;

use App\Domains\Project\ProjectMembers;
use App\Domains\Project\TaskStatus;
use App\Domains\Team\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * A report is a task on its project's board (ADR 0033, merged into one row by ADR 0055): the report row carries the
 * board columns (stage, done_at, position) next to its own. The board status follows the report: akkoord → te doen,
 * vraag open and te testen → wacht, in bouw and PR open → bezig, klaar and afgewezen → afgerond. This class maps statuses and builds
 * the card info the board shows; the task side of creating one (position, board cap) lives in ProjectWork.
 */
final class ReportTasks
{
    public function __construct(private readonly ProjectMembers $members) {}

    /**
     * Ids of the projects this user is tester of (ADR 0076), for ReportReader::waitingOn(); empty for everyone but a member.
     *
     * @return list<string>
     */
    public function testerProjectIds(User $user): array
    {
        return $user->role === UserRole::Member ? $this->members->testerProjectIdsOf($user->id) : [];
    }

    /**
     * Puts the report on the board column of its current status. Done keeps an earlier done time and resets the stage; an
     * open status clears done_at and the archive (a reopened report comes back from the archive, ADR 0039).
     */
    public function applyBoard(Report $report): void
    {
        $status = self::statusOf($report->status);
        if ($status === TaskStatus::Done) {
            $report->done_at ??= CarbonImmutable::now();
            $report->stage = TaskStatus::Todo->value;

            return;
        }
        $report->done_at = null;
        $report->archived_at = null;
        $report->stage = $status->value;
    }

    /**
     * What a board shows on the cards: code, status, who has to act and the reporter, keyed by task id (every task is a
     * report, ADR 0057; `reported` tells whether a reporter filed it).
     * One query for the reports and one for the reporters' names, however many cards (ADR 0033).
     *
     * @param  list<string>  $reportIds  the report ids of the board's cards
     * @return array<string, array{id: string, code: string, status: string, waiting_on: string|null, reporter: string|null, reported: bool, mine: bool, approved: bool}>
     */
    public function cardsFor(User $viewer, array $reportIds): array
    {
        if ($reportIds === []) {
            return [];
        }
        $reports = Report::query()->select(['id', 'project_id', 'number', 'reporter_id', 'status', 'approved_at'])->whereIn('id', $reportIds)->get();
        $names = User::query()->whereIn('id', $reports->pluck('reporter_id')->filter()->unique()->values())->pluck('name', 'id');
        $testerOf = $this->testerProjectIds($viewer);
        $cards = [];
        foreach ($reports as $report) {
            $name = $report->reporter_id === null ? null : ($names[$report->reporter_id] ?? null);
            $cards[$report->id] = [
                'id' => $report->id,
                'code' => $report->code,
                'status' => $report->status->label(),
                'waiting_on' => ReportReader::waitingOn($report, $viewer, $testerOf),
                'reporter' => is_string($name) ? $name : null,
                'reported' => $report->reporter_id !== null,
                'mine' => $report->reporter_id === $viewer->id,
                'approved' => $report->approved_at !== null,
            ];
        }

        return $cards;
    }

    /**
     * Open reports (tasks a reporter filed, ADR 0057) per project, and how many open tasks wait for the viewer: an open
     * question on a report they filed or a task to test, also one nobody filed. For the projects overview (ADR 0036). One
     * query, however many projects.
     *
     * @param  list<string>  $projectIds
     * @return array{open: array<string, int>, waiting: array<string, int>, waiting_ids: list<string>}
     */
    public function overviewFor(User $viewer, array $projectIds): array
    {
        $result = ['open' => [], 'waiting' => [], 'waiting_ids' => []];
        if ($projectIds === []) {
            return $result;
        }
        $reports = Report::query()->select(['id', 'project_id', 'reporter_id', 'status', 'approved_at'])
            ->whereIn('project_id', $projectIds)
            ->whereIn('status', ReportStatus::OPEN)
            ->get();
        $testerOf = $this->testerProjectIds($viewer);
        foreach ($reports as $report) {
            if ($report->reporter_id !== null) {
                $result['open'][$report->project_id] = ($result['open'][$report->project_id] ?? 0) + 1;
            }
            if (ReportReader::waitingOn($report, $viewer, $testerOf) === 'you') {
                $result['waiting'][$report->project_id] = ($result['waiting'][$report->project_id] ?? 0) + 1;
                $result['waiting_ids'][] = $report->id;
            }
        }

        return $result;
    }

    /** Id of the report's card, for a link to it on the board: the report is its own card (ADR 0055). */
    public function taskIdOf(Report $report): string
    {
        return $report->id;
    }

    /** The card's status for a report status. */
    public static function statusOf(ReportStatus $status): TaskStatus
    {
        return match ($status) {
            ReportStatus::Accepted => TaskStatus::Todo,
            ReportStatus::Question, ReportStatus::Testing => TaskStatus::Waiting,
            ReportStatus::Building, ReportStatus::PrOpen => TaskStatus::Doing,
            ReportStatus::Done, ReportStatus::Rejected => TaskStatus::Done,
        };
    }
}
