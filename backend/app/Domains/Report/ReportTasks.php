<?php

namespace App\Domains\Report;

use App\Domains\Project\ProjectWork;
use App\Domains\Project\TaskStatus;
use App\Models\User;

/**
 * Every report is a card on its project's task board (ADR 0033): one task with report_id, titled "TAK-0002 · titel".
 * The card's status follows the report: akkoord → te doen, vraag open → wacht, in bouw and PR open → bezig, klaar and
 * afgewezen → afgerond. The task side lives in ProjectWork (module boundary); this class maps statuses and builds card info.
 */
final class ReportTasks
{
    public function __construct(private readonly ProjectWork $work) {}

    /** Creates the card of a new report at the end of the board; a full board gets no card (ADR 0033). */
    public function createFor(Report $report): void
    {
        $this->work->addReportCard($report->project_id, $report->id, self::title($report), self::statusOf($report->status));
    }

    /** Moves the card to the column of the report's current status (a report without card is left alone). */
    public function follow(Report $report): void
    {
        $this->work->setReportCardStatus($report->id, self::statusOf($report->status));
    }

    /** Gives the card the report's current title ("TAK-0002 · titel"). */
    public function retitle(Report $report): void
    {
        $this->work->setReportCardTitle($report->id, self::title($report));
    }

    /**
     * What a board shows on the cards of reports: code, status, who has to act and the reporter, keyed by report id.
     * One query for the reports and one for the reporters' names, however many cards (ADR 0033).
     *
     * @param  list<string>  $reportIds  the report ids of the board's cards
     * @return array<string, array{id: string, code: string, status: string, waiting_on: string|null, reporter: string|null, mine: bool}>
     */
    public function cardsFor(User $viewer, array $reportIds): array
    {
        if ($reportIds === []) {
            return [];
        }
        $reports = Report::query()->select(['id', 'number', 'reporter_id', 'status'])->whereIn('id', $reportIds)->get();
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

    /**
     * Open reports per project and how many of them wait for the viewer (an open question on a report they filed), for
     * the projects overview (ADR 0036). One query, however many projects.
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
        $reports = Report::query()->select(['id', 'project_id', 'reporter_id', 'status'])
            ->whereIn('project_id', $projectIds)
            ->whereIn('status', ReportStatus::OPEN)
            ->get();
        foreach ($reports as $report) {
            $result['open'][$report->project_id] = ($result['open'][$report->project_id] ?? 0) + 1;
            if (Reports::waitingOn($report, $viewer) === 'you') {
                $result['waiting'][$report->project_id] = ($result['waiting'][$report->project_id] ?? 0) + 1;
                $result['waiting_ids'][] = $report->id;
            }
        }

        return $result;
    }

    /** Id of the report's card, for a link to it on the board. */
    public function taskIdOf(Report $report): ?string
    {
        return $this->work->reportCardId($report->id);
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
