<?php

namespace App\Domains\Project;

/**
 * Read-only project figures for other domains (the start screen, P3). Other domains use this service,
 * never the Project model, so the module boundary stays explicit. Archived projects are left out.
 */
final class ProjectOverview
{
    /**
     * Number of non-archived projects per status; every status is present, also when it is zero.
     *
     * @return array<value-of<ProjectStatus>, int>
     */
    public function countsByStatus(): array
    {
        // One grouped query; toBase() keeps the raw status string as key (no enum cast).
        /** @var array<string, int|string> $rows */
        $rows = Project::query()
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->whereNull('archived_at')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $counts = [];
        foreach (ProjectStatus::cases() as $status) {
            $counts[$status->value] = (int) ($rows[$status->value] ?? 0);
        }

        return $counts;
    }

    /**
     * Active projects in board order (high priority first, then most recently changed), at most $limit.
     *
     * @return list<array{id: string, code: string, name: string, description: string|null, status: string, priority: string, progress: int, archived_at: string|null, created_at: string, updated_at: string}>
     */
    public function active(int $limit): array
    {
        [$prioritySql, $priorityBindings] = ProjectPriority::orderBySql();

        $projects = Project::query()
            ->select(Project::COLUMNS)
            ->whereNull('archived_at')
            ->where('status', ProjectStatus::Active)
            ->orderByRaw($prioritySql, $priorityBindings)
            ->orderByDesc('updated_at')
            ->orderBy('number')
            ->limit($limit)
            ->get();

        return array_values($projects->map(ProjectResource::make(...))->all());
    }
}
