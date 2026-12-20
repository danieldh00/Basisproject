<?php

namespace App\Domains\Wine;

use App\Domains\Recipe\Recipe;
use App\Domains\Recipe\RecipeCatalog;
use App\Domains\Recipe\RecipeResource;

/**
 * Ranks wines for a recipe and recipes for a wine (ADR 0066). Wines without a taste profile and recipes without a pairing
 * profile are left out and counted, so the app can say "3 wijnen hebben nog geen smaakprofiel".
 */
final class PairingFinder
{
    public function __construct(private readonly WineCatalog $wines, private readonly RecipeCatalog $recipes, private readonly WineMatcher $matcher) {}

    /**
     * @return array{recipe: array<string, mixed>, matches: list<array<string, mixed>>, skipped: int}
     */
    public function winesFor(string $recipeId): array
    {
        $recipe = $this->recipes->find($recipeId);
        $dish = $recipe->pairingProfile();
        /** @var list<array{score: int, row: array<string, mixed>}> $scored */
        $scored = [];
        $skipped = 0;
        foreach ($this->wines->list(null, true) as $wine) {
            $match = $dish === null ? null : $this->matcher->score($wine, $dish);
            if ($match === null) {
                $skipped++;

                continue;
            }
            $scored[] = ['score' => $match->score, 'row' => ['wine' => WineResource::one($wine), 'match' => $match->toArray()]];
        }

        return ['recipe' => RecipeResource::summary($recipe), 'matches' => $this->ranked($scored), 'skipped' => $skipped];
    }

    /**
     * @return array{wine: array<string, mixed>, matches: list<array<string, mixed>>, skipped: int}
     */
    public function recipesFor(string $wineId): array
    {
        $wine = $this->wines->find($wineId);
        /** @var list<array{score: int, row: array<string, mixed>}> $scored */
        $scored = [];
        $skipped = 0;
        foreach ($this->recipes->list(null) as $recipe) {
            $dish = $recipe->pairingProfile();
            $match = $dish === null ? null : $this->matcher->score($wine, $dish);
            if ($match === null) {
                $skipped++;

                continue;
            }
            $scored[] = ['score' => $match->score, 'row' => ['recipe' => RecipeResource::summary($recipe), 'match' => $match->toArray()]];
        }

        return ['wine' => WineResource::one($wine), 'matches' => $this->ranked($scored), 'skipped' => $skipped];
    }

    /**
     * Best first; equal scores keep the order of the list (usort is stable since PHP 8.0).
     *
     * @param  list<array{score: int, row: array<string, mixed>}>  $scored
     * @return list<array<string, mixed>>
     */
    private function ranked(array $scored): array
    {
        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_map(static fn (array $entry): array => $entry['row'], $scored);
    }
}
