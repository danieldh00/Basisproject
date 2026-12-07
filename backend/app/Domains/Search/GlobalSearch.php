<?php

namespace App\Domains\Search;

use App\Domains\Idea\IdeaSearch;
use App\Domains\Project\ProjectSearch;

/**
 * One search over projects, tasks and ideas (ADR 0024), for the SPA and the MCP connector. Each kind is
 * searched by its own domain; this only combines the results. Tasks have no tags of their own: with a tag
 * filter they come from the projects that carry those tags.
 */
final class GlobalSearch
{
    public const int DEFAULT_LIMIT = 10;

    public const int MAX_LIMIT = 50;

    /** The kinds, in the order the results are shown. */
    public const array KINDS = ['projects', 'tasks', 'ideas'];

    public function __construct(private readonly ProjectSearch $projects, private readonly IdeaSearch $ideas) {}

    /**
     * @param  list<string>  $kinds  a subset of KINDS; the others are returned empty
     * @param  list<string>  $tags
     * @return array{projects: array{items: list<array<string, mixed>>, more: bool}, tasks: array{items: list<array<string, mixed>>, more: bool}, ideas: array{items: list<array<string, mixed>>, more: bool}}
     */
    public function search(string $term, array $kinds, array $tags, bool $includeArchived, int $limit): array
    {
        $term = trim($term);
        $want = fn (string $kind): bool => in_array($kind, $kinds, true);

        return [
            'projects' => self::page($want('projects') ? $this->projects->projects($term, $tags, $includeArchived, $limit) : [], $limit),
            'tasks' => self::page($want('tasks') ? $this->projects->tasks($term, $tags, $includeArchived, $limit) : [], $limit),
            'ideas' => self::page($want('ideas') ? $this->ideas->ideas($term, $tags, $includeArchived, $limit) : [], $limit),
        ];
    }

    /**
     * The searches fetch one row extra: that row only says there is more.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{items: list<array<string, mixed>>, more: bool}
     */
    private static function page(array $rows, int $limit): array
    {
        return ['items' => array_slice($rows, 0, $limit), 'more' => count($rows) > $limit];
    }
}
