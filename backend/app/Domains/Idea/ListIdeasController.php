<?php

namespace App\Domains\Idea;

use Illuminate\Http\JsonResponse;

/**
 * Active ideas (or the archive), newest first.
 */
final class ListIdeasController
{
    /** One owner; a hard cap keeps the query bounded until there is paging (P4 adds search). */
    private const int LIMIT = 500;

    public function __invoke(ListIdeasRequest $request): JsonResponse
    {
        $archived = $request->validated('archived') === '1';
        $status = $request->validated('status');

        $ideas = Idea::queryForApi()
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->when(is_string($status), fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('number')
            ->limit(self::LIMIT)
            ->get();

        return new JsonResponse(['data' => $ideas->map(IdeaResource::make(...))->all()]);
    }
}
