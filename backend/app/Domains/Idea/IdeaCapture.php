<?php

namespace App\Domains\Idea;

/**
 * Idea operations for other domains (the MCP connector, P5). Other domains use this service, never the Idea model.
 */
final class IdeaCapture
{
    /** A chat client asks for small lists. */
    public const int LIST_LIMIT = 100;

    /**
     * Records a new idea with status New.
     *
     * @return array{id: string, code: string, title: string, description: string|null, status: string, project: array{id: string, code: string, name: string}|null, tags: list<array{id: string, name: string, color: string}>, converted_at: string|null, archived_at: string|null, created_at: string, updated_at: string}
     */
    public function create(string $title, ?string $description): array
    {
        $idea = Idea::query()->create(['title' => $title, 'description' => $description]);

        // `number` is filled by the database (identity column).
        return IdeaResource::make(Idea::findForApi($idea->id));
    }

    /**
     * Non-archived ideas, newest first, optionally one status (converted ones only when asked).
     *
     * @return list<array<string, mixed>>
     */
    public function list(?IdeaStatus $status): array
    {
        $ideas = Idea::queryForApi()
            ->whereNull('archived_at')
            ->when(
                $status !== null,
                fn ($query) => $query->where('status', $status),
                fn ($query) => $query->where('status', '!=', IdeaStatus::Converted),
            )
            ->orderByDesc('created_at')
            ->orderByDesc('number')
            ->limit(self::LIST_LIMIT)
            ->get();

        return IdeaResource::collection($ideas);
    }
}
