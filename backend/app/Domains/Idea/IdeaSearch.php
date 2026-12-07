<?php

namespace App\Domains\Idea;

use App\Domains\Tag\TagLinks;
use App\Support\TextMatch;
use Illuminate\Database\Eloquent\Builder;

/**
 * Searches ideas for the global search (ADR 0024). Other domains use this service, never the Idea model.
 * Fetches one row more than asked, so the caller knows there is more.
 */
final class IdeaSearch
{
    /** "IDE-7", "ide7" or "IDE-0007": an idea code. */
    private const string CODE_PATTERN = '/^ide-?0*(\d{1,9})$/i';

    /**
     * Ideas whose code, title or description matches the term (or all, with an empty term), that carry all of
     * the tags. Archived ideas only with $includeArchived. Newest first among equal matches.
     *
     * @param  list<string>  $tags
     * @return list<array{id: string, code: string, title: string, status: string, archived: bool, tags: list<array{id: string, name: string, color: string}>}>
     */
    public function ideas(string $term, array $tags, bool $includeArchived, int $limit): array
    {
        $query = Idea::query()->select(['id', 'number', 'title', 'status', 'archived_at'])
            ->when(! $includeArchived, fn (Builder $inner) => $inner->whereNull('archived_at'))
            ->when($tags !== [], fn (Builder $inner) => $inner->whereIn('id', TagLinks::ideaIdsWithAll($tags)));

        if ($term !== '') {
            $number = preg_match(self::CODE_PATTERN, $term, $match) === 1 ? (int) $match[1] : null;
            $query->where(function (Builder $inner) use ($term, $number): void {
                TextMatch::where($inner->getQuery(), ['title', 'description'], $term);
                if ($number !== null) {
                    $inner->orWhere('number', $number);
                }
            });
            if ($number !== null) {
                $query->orderByRaw('number = ? desc', [$number]);
            }
            TextMatch::orderBy($query->getQuery(), 'title', $term);
        }
        $rows = $query->orderByDesc('created_at')->orderByDesc('number')->limit($limit + 1)->get();
        $tagsById = TagLinks::forIdeas(array_map(fn (Idea $idea): string => $idea->id, array_values($rows->all())));

        return array_values($rows->map(fn (Idea $idea): array => [
            'id' => $idea->id,
            'code' => $idea->code,
            'title' => $idea->title,
            'status' => $idea->status->value,
            'archived' => $idea->archived_at !== null,
            'tags' => $tagsById[$idea->id] ?? [],
        ])->all());
    }
}
