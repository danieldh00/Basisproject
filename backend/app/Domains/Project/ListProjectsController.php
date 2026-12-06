<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

/**
 * Active projects (or the archive), high priority first, then most recently changed.
 */
final class ListProjectsController
{
    /** One owner; a hard cap keeps the query bounded until there is paging (P4 adds search). */
    private const int LIMIT = 500;

    public function __invoke(ListProjectsRequest $request): JsonResponse
    {
        $archived = $request->validated('archived') === '1';
        $status = $request->validated('status');
        [$prioritySql, $priorityBindings] = ProjectPriority::orderBySql();

        $projects = Project::query()
            ->select(Project::COLUMNS)
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->when(is_string($status), fn ($q) => $q->where('status', $status))
            ->orderByRaw($prioritySql, $priorityBindings)
            ->orderByDesc('updated_at')
            ->orderBy('number')
            ->limit(self::LIMIT)
            ->get();

        return new JsonResponse(['data' => $projects->map(ProjectResource::make(...))->all()]);
    }
}
