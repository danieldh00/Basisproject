<?php

namespace App\Domains\Wine;

use Illuminate\Support\Collection;

/**
 * Reads for the API and the MCP tools (ADR 0066). Other domains use this, never the model.
 */
final class WineCatalog
{
    /**
     * @return Collection<int, Wine>
     */
    public function list(?WineKind $kind, bool $inStockOnly = false): Collection
    {
        return Wine::queryForApi()
            ->whereNull('archived_at')
            ->when($kind !== null, fn ($q) => $q->where('kind', $kind))
            ->when($inStockOnly, fn ($q) => $q->where('bottles', '>', 0))
            ->orderBy('kind')
            ->orderBy('name')
            ->limit(Wine::LIMIT)
            ->get();
    }

    /**
     * Every wine with a verdict, also one that is out of the cellar: the owner drank it, so it counts for the taste profile.
     *
     * @return Collection<int, Wine>
     */
    public function rated(): Collection
    {
        return Wine::queryForApi()->whereNotNull('verdict')->orderByDesc('rated_at')->limit(Wine::LIMIT)->get();
    }

    /** Number of bottles in the cellar. */
    public function bottleCount(): int
    {
        return (int) Wine::query()->whereNull('archived_at')->sum('bottles');
    }

    /** One wine, or ModelNotFoundException (404). */
    public function find(string $id): Wine
    {
        return Wine::queryForApi()->findOrFail($id);
    }
}
