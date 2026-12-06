<?php

namespace App\Domains\Idea;

/**
 * Read-only idea figures for other domains (the start screen, P3). Other domains use this service,
 * never the Idea model, so the module boundary stays explicit.
 */
final class IdeaOverview
{
    /**
     * The newest open ideas: not archived and not yet converted (a converted idea lives on as a project).
     *
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit): array
    {
        $ideas = Idea::queryForApi()
            ->whereNull('archived_at')
            ->where('status', '!=', IdeaStatus::Converted)
            ->orderByDesc('created_at')
            ->orderByDesc('number')
            ->limit($limit)
            ->get();

        return IdeaResource::collection($ideas);
    }
}
