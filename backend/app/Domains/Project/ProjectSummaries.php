<?php

namespace App\Domains\Project;

use App\Domains\Report\ReportTasks;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The projects overview (ADR 0036): per visible, non-archived project the number of open tasks per status, its open
 * reports and how many wait for the viewer, and its most important open tasks. A fixed number of queries, however many
 * projects: the visible ids, the counts, the reports, the top tasks and the report cards of those tasks.
 */
final class ProjectSummaries
{
    /** Open tasks shown per project. */
    public const int TOP = 3;

    public function __construct(private readonly ReportTasks $reports) {}

    /**
     * @return list<array{project_id: string, todo: int, doing: int, waiting: int, reports_open: int, waiting_on_you: int, top_tasks: list<array{id: string, title: string, status: string, report: array{id: string, code: string, waiting_on: string|null}|null}>}>
     */
    public function for(User $viewer): array
    {
        $memberId = $viewer->isOwner() ? null : $viewer->id;
        /** @var list<string> $projectIds */
        $projectIds = Project::inBoardOrder(Project::visibleTo(Project::query()->select('id'), $memberId))
            ->whereNull('archived_at')
            ->limit(ListProjectsController::LIMIT)
            ->pluck('id')
            ->all();
        if ($projectIds === []) {
            return [];
        }

        $counts = $this->openCounts($projectIds);
        $reports = $this->reports->overviewFor($viewer, $projectIds);
        $top = $this->topTasks($projectIds, $reports['waiting_ids']);
        $cards = $this->reports->cardsFor($viewer, array_values(array_unique(array_filter(array_column($top, 'report_id'), is_string(...)))));

        $tasksByProject = [];
        foreach ($top as $row) {
            $card = is_string($row['report_id']) ? ($cards[$row['report_id']] ?? null) : null;
            $tasksByProject[$row['project_id']][] = [
                'id' => $row['id'],
                'title' => $row['title'],
                'status' => (TaskStatus::tryFrom($row['stage']) ?? TaskStatus::Todo)->value,
                'report' => $card === null ? null : ['id' => $card['id'], 'code' => $card['code'], 'waiting_on' => $card['waiting_on']],
            ];
        }

        return array_map(fn (string $id): array => [
            'project_id' => $id,
            'todo' => $counts[$id][TaskStatus::Todo->value] ?? 0,
            'doing' => $counts[$id][TaskStatus::Doing->value] ?? 0,
            'waiting' => $counts[$id][TaskStatus::Waiting->value] ?? 0,
            'reports_open' => $reports['open'][$id] ?? 0,
            'waiting_on_you' => $reports['waiting'][$id] ?? 0,
            'top_tasks' => $tasksByProject[$id] ?? [],
        ], $projectIds);
    }

    /**
     * Open tasks per project and stage, in one grouped query.
     *
     * @param  list<string>  $projectIds
     * @return array<string, array<string, int>>
     */
    private function openCounts(array $projectIds): array
    {
        $rows = DB::table('project_tasks')
            ->selectRaw('project_id, stage, count(*) as total')
            ->whereIn('project_id', $projectIds)
            ->whereNull('done_at')
            ->groupBy('project_id', 'stage')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[self::text($row->project_id ?? null)][self::text($row->stage ?? null)] = is_numeric($row->total ?? null) ? (int) $row->total : 0;
        }

        return $counts;
    }

    /**
     * The first TOP open tasks of every project: reports that wait for the viewer first, then "bezig", "wacht" and
     * "te doen", each in board order. One query with a window function.
     *
     * @param  list<string>  $projectIds
     * @param  list<string>  $waitingReportIds
     * @return list<array{id: string, project_id: string, title: string, stage: string, report_id: string|null}>
     */
    private function topTasks(array $projectIds, array $waitingReportIds): array
    {
        $bindings = [];
        $rank = 'case';
        if ($waitingReportIds !== []) {
            $rank .= ' when report_id in ('.implode(',', array_fill(0, count($waitingReportIds), '?')).') then 0';
            $bindings = $waitingReportIds;
        }
        $rank .= ' when stage = ? then 1 when stage = ? then 2 else 3 end';
        $bindings[] = TaskStatus::Doing->value;
        $bindings[] = TaskStatus::Waiting->value;

        $ranked = DB::table('project_tasks')
            ->select(['id', 'project_id', 'title', 'stage', 'report_id'])
            ->selectRaw("row_number() over (partition by project_id order by {$rank}, position, created_at, id) as place", $bindings)
            ->whereIn('project_id', $projectIds)
            ->whereNull('done_at');

        $rows = DB::query()->fromSub($ranked, 'ranked')
            ->select(['id', 'project_id', 'title', 'stage', 'report_id'])
            ->where('place', '<=', self::TOP)
            ->orderBy('project_id')
            ->orderBy('place')
            ->get();

        $tasks = [];
        foreach ($rows as $row) {
            $reportId = $row->report_id ?? null;
            $tasks[] = [
                'id' => self::text($row->id ?? null),
                'project_id' => self::text($row->project_id ?? null),
                'title' => self::text($row->title ?? null),
                'stage' => self::text($row->stage ?? null),
                'report_id' => is_string($reportId) ? $reportId : null,
            ];
        }

        return $tasks;
    }

    /** A column of a raw query row as text ('' when missing). */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
