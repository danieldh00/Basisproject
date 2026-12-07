<?php

namespace App\Domains\Tag;

use Illuminate\Database\Eloquent\Builder;

/**
 * The API shape of a tag in the management list, with how often it is used.
 */
final class TagResource
{
    /** One owner; a hard cap keeps the list bounded. */
    private const int LIMIT = 500;

    /**
     * All tags with their use counts, by name, in one query (two subselects, no N+1).
     *
     * @return list<array{id: string, name: string, color: string, project_count: int, idea_count: int}>
     */
    public static function all(): array
    {
        return self::shapeAll(self::withCounts()->orderBy('name')->limit(self::LIMIT));
    }

    /**
     * One tag with its use counts, or throws ModelNotFoundException (404).
     *
     * @return array{id: string, name: string, color: string, project_count: int, idea_count: int}
     */
    public static function find(string $id): array
    {
        return self::shape(self::withCounts()->findOrFail($id));
    }

    /**
     * @return Builder<Tag>
     */
    private static function withCounts(): Builder
    {
        return Tag::query()->select(Tag::COLUMNS)
            ->selectSub('select count(*) from project_tag where project_tag.tag_id = tags.id', 'project_count')
            ->selectSub('select count(*) from idea_tag where idea_tag.tag_id = tags.id', 'idea_count');
    }

    /**
     * @param  Builder<Tag>  $query
     * @return list<array{id: string, name: string, color: string, project_count: int, idea_count: int}>
     */
    private static function shapeAll(Builder $query): array
    {
        return array_values($query->get()->map(self::shape(...))->all());
    }

    /**
     * @return array{id: string, name: string, color: string, project_count: int, idea_count: int}
     */
    private static function shape(Tag $tag): array
    {
        $projects = $tag->getAttribute('project_count');
        $ideas = $tag->getAttribute('idea_count');

        return [
            'id' => $tag->id,
            'name' => $tag->name,
            'color' => $tag->color->value,
            'project_count' => is_numeric($projects) ? (int) $projects : 0,
            'idea_count' => is_numeric($ideas) ? (int) $ideas : 0,
        ];
    }
}
