<?php

namespace App\Domains\Project;

use App\Domains\Tag\TagLinks;
use App\Domains\Tag\TagName;
use Illuminate\Http\JsonResponse;

/**
 * Active projects (or the archive), high priority first, then most recently changed.
 */
final class ListProjectsController
{
    /** A personal dashboard with few projects; a hard cap keeps the query bounded until there is paging (search: GET /api/search). Also the activity list's cap. */
    public const int LIMIT = 500;

    public function __invoke(ListProjectsRequest $request): JsonResponse
    {
        $archived = $request->validated('archived') === '1';
        $status = $request->validated('status');
        $tags = TagName::fromValidated($request->validated('tags')) ?? [];

        $projects = Project::inBoardOrder(Project::visibleTo(Project::queryForApi(), $request->memberId()))
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->when(is_string($status), fn ($q) => $q->where('status', $status))
            ->when($tags !== [], fn ($q) => $q->whereIn('id', TagLinks::projectIdsWithAll($tags)))
            ->limit(self::LIMIT)
            ->get();

        return new JsonResponse(['data' => ProjectResource::collection($projects)]);
    }
}
