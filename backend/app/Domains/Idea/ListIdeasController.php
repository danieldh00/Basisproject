<?php

namespace App\Domains\Idea;

use App\Domains\Tag\TagLinks;
use App\Domains\Tag\TagName;
use Illuminate\Http\JsonResponse;

/**
 * Active ideas (or the archive), newest first.
 */
final class ListIdeasController
{
    /** One owner; a hard cap keeps the query bounded until there is paging (search: GET /api/search). */
    private const int LIMIT = 500;

    public function __invoke(ListIdeasRequest $request): JsonResponse
    {
        $archived = $request->validated('archived') === '1';
        $status = $request->validated('status');
        $tags = TagName::fromValidated($request->validated('tags')) ?? [];

        $ideas = Idea::queryForApi()
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->when(is_string($status), fn ($q) => $q->where('status', $status))
            ->when($tags !== [], fn ($q) => $q->whereIn('id', TagLinks::ideaIdsWithAll($tags)))
            ->orderByDesc('created_at')
            ->orderByDesc('number')
            ->limit(self::LIMIT)
            ->get();

        return new JsonResponse(['data' => IdeaResource::collection($ideas)]);
    }
}
