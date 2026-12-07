<?php

namespace App\Domains\Idea;

use Carbon\CarbonImmutable;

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

    /**
     * Ideas created since $from (archived ones left out, converted ones kept: they show what moved on),
     * newest first, at most $limit. Compact shape for overviews.
     *
     * @return list<array{code: string, title: string, status: string, created_at: string}>
     */
    public function createdSince(CarbonImmutable $from, int $limit): array
    {
        $ideas = Idea::query()
            ->select(['id', 'number', 'title', 'status', 'created_at'])
            ->whereNull('archived_at')
            ->where('created_at', '>=', $from)
            ->orderByDesc('created_at')
            ->orderByDesc('number')
            ->limit($limit)
            ->get();

        return array_values($ideas->map(fn (Idea $idea): array => [
            'code' => $idea->code,
            'title' => $idea->title,
            'status' => $idea->status->value,
            'created_at' => $idea->created_at->utc()->toIso8601ZuluString(),
        ])->all());
    }

    /** Number of ideas created since $from, archived ones left out: exact, also above the list limit. */
    public function countCreatedSince(CarbonImmutable $from): int
    {
        return Idea::query()->whereNull('archived_at')->where('created_at', '>=', $from)->count();
    }
}
