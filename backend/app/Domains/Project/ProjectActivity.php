<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Read-only activity per project over a period (P5 part 2, ADR 0022): what was finished, what was added and
 * which active projects have stood still. Other domains (the MCP activity overview) use this service, never
 * the models. Fixed number of queries, whatever the number of projects (no N+1). Archived projects are left out.
 */
final class ProjectActivity
{
    /** An active project without any change for this many days counts as stalled. */
    public const int STALL_DAYS = 14;

    /** Finished task titles per project in the overview; the counts stay exact. */
    public const int DONE_TITLES_PER_PROJECT = 10;

    /**
     * @return list<array{code: string, name: string, status: string, priority: string, progress: int, tasks_done: int, tasks_total: int, done_in_period: int, added_in_period: int, last_activity_at: string, stalled: bool, done_tasks: list<array{title: string, done_at: string, github_issue_number: int|null}>}>
     */
    public function since(CarbonImmutable $from, CarbonImmutable $now): array
    {
        $projects = Project::inBoardOrder(Project::queryForApi())->whereNull('archived_at')->get();
        if ($projects->isEmpty()) {
            return [];
        }

        $ids = array_values($projects->map(fn (Project $project): string => $project->id)->all());
        $stats = $this->periodStats($ids, $from);
        $doneTasks = $this->doneTasks($ids, $from);
        $stallBefore = $now->subDays(self::STALL_DAYS);

        $list = [];
        foreach ($projects as $project) {
            $row = $stats[$project->id] ?? ['done' => 0, 'added' => 0, 'last_task_change' => null];
            $lastActivity = $project->updated_at;
            if ($row['last_task_change'] !== null && $row['last_task_change']->greaterThan($lastActivity)) {
                $lastActivity = $row['last_task_change'];
            }

            $list[] = [
                'code' => $project->code,
                'name' => $project->name,
                'status' => $project->status->value,
                'priority' => $project->priority->value,
                'progress' => $project->effectiveProgress(),
                'tasks_done' => (int) $project->tasks_done_count,
                'tasks_total' => (int) $project->tasks_count,
                'done_in_period' => $row['done'],
                'added_in_period' => $row['added'],
                'last_activity_at' => $lastActivity->utc()->toIso8601ZuluString(),
                'stalled' => $project->status === ProjectStatus::Active && $lastActivity->lessThan($stallBefore),
                'done_tasks' => $doneTasks[$project->id] ?? [],
            ];
        }

        return $list;
    }

    /**
     * Per project: tasks finished and added since $from, and the latest task change (any time). One grouped query.
     *
     * @param  list<string>  $ids
     * @return array<string, array{done: int, added: int, last_task_change: CarbonImmutable|null}>
     */
    private function periodStats(array $ids, CarbonImmutable $from): array
    {
        $rows = DB::table('project_tasks')
            ->selectRaw('project_id, count(*) filter (where done_at >= ?) as done, count(*) filter (where created_at >= ?) as added, max(updated_at) as last_change', [$from, $from])
            ->whereIn('project_id', $ids)
            ->groupBy('project_id')
            ->get();

        $stats = [];
        foreach ($rows as $row) {
            /** @var object{project_id: string, done: int|string, added: int|string, last_change: string|null} $row */
            $stats[$row->project_id] = [
                'done' => (int) $row->done,
                'added' => (int) $row->added,
                'last_task_change' => $row->last_change === null ? null : CarbonImmutable::parse($row->last_change),
            ];
        }

        return $stats;
    }

    /**
     * The newest finished tasks per project since $from, at most DONE_TITLES_PER_PROJECT each. One query.
     *
     * @param  list<string>  $ids
     * @return array<string, list<array{title: string, done_at: string, github_issue_number: int|null}>>
     */
    private function doneTasks(array $ids, CarbonImmutable $from): array
    {
        $ranked = DB::table('project_tasks')
            ->select(['id', 'project_id', 'title', 'done_at', 'github_issue_number'])
            ->selectRaw('row_number() over (partition by project_id order by done_at desc, id) as done_rank')
            ->whereIn('project_id', $ids)
            ->where('done_at', '>=', $from);

        $rows = DB::query()->fromSub($ranked, 'ranked')
            ->select(['project_id', 'title', 'done_at', 'github_issue_number'])
            ->where('done_rank', '<=', self::DONE_TITLES_PER_PROJECT)
            ->orderBy('project_id')
            ->orderByDesc('done_at')
            ->orderBy('id')
            ->get();

        $tasks = [];
        foreach ($rows as $row) {
            /** @var object{project_id: string, title: string, done_at: string, github_issue_number: int|string|null} $row */
            $tasks[$row->project_id][] = [
                'title' => $row->title,
                'done_at' => CarbonImmutable::parse($row->done_at)->utc()->toIso8601ZuluString(),
                'github_issue_number' => $row->github_issue_number === null ? null : (int) $row->github_issue_number,
            ];
        }

        return $tasks;
    }
}
