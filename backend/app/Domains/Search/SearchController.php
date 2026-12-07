<?php

namespace App\Domains\Search;

use App\Domains\Tag\TagName;
use Illuminate\Http\JsonResponse;

/**
 * Global search over projects, tasks and ideas (ADR 0024). Results per kind, best match first.
 */
final class SearchController
{
    public function __invoke(SearchRequest $request, GlobalSearch $search): JsonResponse
    {
        $term = $request->validated('q');
        $types = $request->validated('types');
        $limit = $request->validated('limit');

        return new JsonResponse(['data' => $search->search(
            is_string($term) ? $term : '',
            is_array($types) ? array_values(array_map(fn (mixed $type): string => is_string($type) ? $type : '', $types)) : GlobalSearch::KINDS,
            TagName::fromValidated($request->validated('tags')) ?? [],
            $request->validated('archived') === '1',
            is_numeric($limit) ? (int) $limit : GlobalSearch::DEFAULT_LIMIT,
        )]);
    }
}
