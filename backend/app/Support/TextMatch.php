<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Text search on PostgreSQL for the global search (ADR 0024): a column matches when it contains the term
 * (ILIKE, case-insensitive) or when a word in it looks like the term (pg_trgm word similarity, so a typo
 * such as "hardlopn" still finds "hardlopen"). Both use the GIN trigram indexes from migration 0016.
 * Shared by the domains that search their own tables; it knows no domain itself.
 */
final class TextMatch
{
    /** Escapes the LIKE wildcards so the term is matched literally (PostgreSQL's default escape is \). */
    public static function contains(string $term): string
    {
        return '%'.addcslashes($term, '\\%_').'%';
    }

    /** Pattern for "starts with the term", literal. */
    public static function startsWith(string $term): string
    {
        return addcslashes($term, '\\%_').'%';
    }

    /**
     * Keeps rows where any of the columns contains or resembles the term. Column names come from code only.
     *
     * @param  list<literal-string>  $columns
     */
    public static function where(Builder $query, array $columns, string $term): void
    {
        $query->where(function (Builder $inner) use ($columns, $term): void {
            foreach ($columns as $column) {
                $inner->orWhere($column, 'ilike', self::contains($term))
                    ->orWhereRaw('? <% '.$column, [$term]);
            }
        });
    }

    /**
     * Best match first on the main column: starts with the term, then contains it, then by word similarity.
     *
     * @param  literal-string  $column
     */
    public static function orderBy(Builder $query, string $column, string $term): void
    {
        $query->orderByRaw(
            "case when {$column} ilike ? then 0 when {$column} ilike ? then 1 else 2 end",
            [self::startsWith($term), self::contains($term)],
        )->orderByRaw("word_similarity(?, {$column}) desc", [$term]);
    }
}
