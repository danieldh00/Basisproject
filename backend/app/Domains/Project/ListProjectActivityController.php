<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

/**
 * The board's short activity per project (ADR 0022), for all active projects with a repository, in one query.
 * Rows of a repository the project no longer links are left out (a new fetch is queued on the change).
 * Capped like the board itself (ListProjectsController::LIMIT); the frontend schema uses the same number.
 */
final class ListProjectActivityController
{
    public function __invoke(): JsonResponse
    {
        $columns = array_map(fn (string $column): string => "project_github_activity.{$column}", ProjectGithubActivity::SUMMARY_COLUMNS);
        $rows = ProjectGithubActivity::query()
            ->select($columns)
            ->join('projects', 'projects.id', '=', 'project_github_activity.project_id')
            ->whereColumn('projects.github_repo', 'project_github_activity.github_repo')
            ->whereNull('projects.archived_at')
            ->orderBy('projects.number')
            ->limit(ListProjectsController::LIMIT)
            ->get();

        return new JsonResponse(['data' => $rows->map(ProjectActivityResource::summary(...))->values()]);
    }
}
