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
}
