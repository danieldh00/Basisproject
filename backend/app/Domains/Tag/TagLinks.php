<?php

namespace App\Domains\Tag;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The service other domains use for tags (docs/ARCHITECTUUR.md: no direct use of the Tag model across
 * domains). Projects and ideas show their tags, replace them and filter on them through here.
 */
final class TagLinks
{
    /** The link table and its key column per kind of item. */
    private const array LINKS = [
        'project' => ['table' => 'project_tag', 'key' => 'project_id'],
        'idea' => ['table' => 'idea_tag', 'key' => 'idea_id'],
    ];

    /**
     * Tags per project id, sorted by name, in one query (no N+1). Projects without tags are left out.
     *
     * @param  list<string>  $projectIds
     * @return array<string, list<array{id: string, name: string, color: string}>>
     */
    public static function forProjects(array $projectIds): array
    {
        return self::forItems('project', $projectIds);
    }

    /**
     * Tags per idea id, sorted by name, in one query (no N+1). Ideas without tags are left out.
     *
     * @param  list<string>  $ideaIds
     * @return array<string, list<array{id: string, name: string, color: string}>>
     */
    public static function forIdeas(array $ideaIds): array
    {
        return self::forItems('idea', $ideaIds);
    }

    /**
     * Replaces the tags of a project with these (normalized) names; unknown names become new grey tags.
     * Returns whether a link was added or removed.
     *
     * @param  list<string>  $names
     */
    public static function setForProject(string $projectId, array $names): bool
    {
        return self::setForItem('project', $projectId, $names);
    }

    /**
     * Replaces the tags of an idea with these (normalized) names; unknown names become new grey tags.
     * Returns whether a link was added or removed.
     *
     * @param  list<string>  $names
     */
    public static function setForIdea(string $ideaId, array $names): bool
    {
        return self::setForItem('idea', $ideaId, $names);
    }

    /**
     * Subquery of the project ids that carry ALL of these tag names, for `whereIn('id', …)`.
     *
     * @param  list<string>  $names
     */
    public static function projectIdsWithAll(array $names): Builder
    {
        return self::idsWithAll('project', $names);
    }

    /**
     * Subquery of the idea ids that carry ALL of these tag names, for `whereIn('id', …)`.
     *
     * @param  list<string>  $names
     */
    public static function ideaIdsWithAll(array $names): Builder
    {
        return self::idsWithAll('idea', $names);
    }

    /**
     * @param  'project'|'idea'  $kind
     * @param  list<string>  $ids
     * @return array<string, list<array{id: string, name: string, color: string}>>
     */
    private static function forItems(string $kind, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        ['table' => $table, 'key' => $key] = self::LINKS[$kind];

        $rows = DB::table($table)
            ->join('tags', 'tags.id', '=', $table.'.tag_id')
            ->whereIn($table.'.'.$key, array_values(array_unique($ids)))
            ->orderBy('tags.name')
            ->get([$table.'.'.$key.' as item_id', 'tags.id', 'tags.name', 'tags.color']);

        $tags = [];
        foreach ($rows as $row) {
            /** @var object{item_id: string, id: string, name: string, color: string} $row */
            $tags[$row->item_id][] = ['id' => $row->id, 'name' => $row->name, 'color' => $row->color];
        }

        return $tags;
    }

    /**
     * Joins a surrounding transaction; runs in its own otherwise.
     *
     * @param  'project'|'idea'  $kind
     * @param  list<string>  $names
     */
    private static function setForItem(string $kind, string $itemId, array $names): bool
    {
        ['table' => $table, 'key' => $key] = self::LINKS[$kind];
        $names = array_values(array_unique($names));

        return DB::transaction(function () use ($table, $key, $itemId, $names): bool {
            $tagIds = [];
            if ($names !== []) {
                $now = now();
                // A concurrent request may create the same tag: the unique name makes the second insert a no-op.
                // FOR SHARE keeps a delete of the rows found waiting until the links are in. A tag deleted between
                // the insert and the select is missing from the result; one more round creates it again.
                for ($round = 0; $round < 2 && count($tagIds) < count($names); $round++) {
                    DB::table('tags')->insertOrIgnore(array_map(fn (string $name): array => [
                        'id' => (string) Str::uuid7(), 'name' => $name, 'color' => TagColor::Gray->value, 'created_at' => $now, 'updated_at' => $now,
                    ], $names));
                    /** @var list<string> $tagIds uuid column, always a string */
                    $tagIds = DB::table('tags')
                        ->whereIn('name', $names)
                        ->sharedLock()
                        ->pluck('id')
                        ->values()
                        ->all();
                }
                if (count($tagIds) < count($names)) {
                    // Never store a smaller set than asked for; the transaction rolls back.
                    throw new ConflictHttpException('Tags changed concurrently; try again.');
                }
            }

            $removed = DB::table($table)->where($key, $itemId)
                ->when($tagIds !== [], fn ($query) => $query->whereNotIn('tag_id', $tagIds))
                ->delete();
            $added = DB::table($table)->insertOrIgnore(array_map(fn (string $tagId): array => [$key => $itemId, 'tag_id' => $tagId], $tagIds));

            return $removed > 0 || $added > 0;
        });
    }

    /**
     * @param  'project'|'idea'  $kind
     * @param  list<string>  $names
     */
    private static function idsWithAll(string $kind, array $names): Builder
    {
        ['table' => $table, 'key' => $key] = self::LINKS[$kind];
        $names = array_values(array_unique($names));

        return DB::table($table)
            ->join('tags', 'tags.id', '=', $table.'.tag_id')
            ->whereIn('tags.name', $names)
            ->groupBy($table.'.'.$key)
            ->havingRaw('count(*) = ?', [count($names)])
            ->select($table.'.'.$key);
    }
}
