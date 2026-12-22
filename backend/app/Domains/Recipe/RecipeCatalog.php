<?php

namespace App\Domains\Recipe;

use Illuminate\Support\Collection;

/**
 * Reads for the API and the MCP tools (ADR 0054). Other domains use this, never the models.
 */
final class RecipeCatalog
{
    /** A phone screen and a chat client both want small lists. */
    public const int LIMIT = 200;

    /**
     * @return Collection<int, Recipe>
     */
    public function list(?Appliance $appliance, bool $archived = false): Collection
    {
        return Recipe::queryForApi()
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->when($appliance !== null, fn ($q) => $q->where('appliance', $appliance))
            ->orderBy('appliance')
            ->orderBy('title')
            ->limit(self::LIMIT)
            ->get();
    }

    /** Number of active recipes. */
    public function count(): int
    {
        return Recipe::query()->whereNull('archived_at')->count();
    }

    /** One active recipe, or ModelNotFoundException (404). */
    public function find(string $id): Recipe
    {
        return Recipe::queryForApi()->whereNull('archived_at')->findOrFail($id);
    }
}
