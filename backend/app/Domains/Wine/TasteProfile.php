<?php

namespace App\Domains\Wine;

use Illuminate\Support\Collection;

/**
 * Builds the owner's taste profile from his verdicts (ADR 0066). He only says liked, ok or disliked; the traits of each
 * wine (body, tannin, oak, ...) come from Claude. The profile is what the liked wines have in common and what the
 * disliked ones share. Under three rated wines there is no profile, under eight it is marked preliminary.
 */
final class TasteProfile
{
    public const int MIN_WINES = 3;

    public const int RELIABLE_WINES = 8;

    /** The most entries in a list of grapes, regions or aromas. */
    private const int TOP = 5;

    /**
     * @param  Collection<int, Wine>  $wines  wines with a verdict
     * @return array{
     *     based_on: int,
     *     liked: int,
     *     ok: int,
     *     disliked: int,
     *     confidence: string,
     *     traits: list<array{trait: string, liked: float|null, disliked: float|null, consistent: bool}>,
     *     kinds: array{like: list<string>, avoid: list<string>},
     *     grapes: array{like: list<string>, avoid: list<string>},
     *     regions: array{like: list<string>, avoid: list<string>},
     *     aromas: array{like: list<string>, avoid: list<string>},
     *     impressions: array{like: list<string>, avoid: list<string>},
     *     price: array{typical_cents: int|null, max_cents: int|null},
     *     buy: list<array{id: string, name: string, producer: string|null, vintage: int|null}>,
     *     skip: list<array{id: string, name: string, producer: string|null, vintage: int|null}>,
     * }
     */
    public function build(Collection $wines): array
    {
        $liked = $wines->filter(static fn (Wine $wine): bool => $wine->verdict === Verdict::Liked)->values();
        $disliked = $wines->filter(static fn (Wine $wine): bool => $wine->verdict === Verdict::Disliked)->values();
        $count = $wines->count();

        return [
            'based_on' => $count,
            'liked' => $liked->count(),
            'ok' => $count - $liked->count() - $disliked->count(),
            'disliked' => $disliked->count(),
            'confidence' => $count < self::MIN_WINES ? 'none' : ($count < self::RELIABLE_WINES ? 'preliminary' : 'reliable'),
            'traits' => $this->traits($liked, $disliked),
            'kinds' => $this->tally($wines, static fn (Wine $wine): array => [$wine->kind->value]),
            'grapes' => $this->tally($wines, static fn (Wine $wine): array => $wine->grapes),
            'regions' => $this->tally($wines, static fn (Wine $wine): array => array_values(array_filter([$wine->region, $wine->country]))),
            'aromas' => $this->tally($wines, static fn (Wine $wine): array => $wine->aromas),
            'impressions' => $this->tally($wines, static fn (Wine $wine): array => $wine->impressions),
            'price' => $this->price($liked),
            'buy' => $this->names($liked->filter(static fn (Wine $wine): bool => $wine->would_rebuy === true)),
            'skip' => $this->names($disliked),
        ];
    }

    /**
     * Per trait the average of the liked and of the disliked wines, and whether the liked ones agree (a spread of at most 0.9).
     *
     * @param  Collection<int, Wine>  $liked
     * @param  Collection<int, Wine>  $disliked
     * @return list<array{trait: string, liked: float|null, disliked: float|null, consistent: bool}>
     */
    private function traits(Collection $liked, Collection $disliked): array
    {
        $result = [];
        foreach (WineProfile::TRAITS as $trait) {
            $likedValues = $this->values($liked, $trait);
            $dislikedValues = $this->values($disliked, $trait);
            if ($likedValues === [] && $dislikedValues === []) {
                continue;
            }
            $result[] = [
                'trait' => $trait,
                'liked' => $likedValues === [] ? null : round(array_sum($likedValues) / count($likedValues), 1),
                'disliked' => $dislikedValues === [] ? null : round(array_sum($dislikedValues) / count($dislikedValues), 1),
                'consistent' => count($likedValues) >= 2 && $this->spread($likedValues) <= 0.9,
            ];
        }

        return $result;
    }

    /**
     * @param  Collection<int, Wine>  $wines
     * @return list<int>
     */
    private function values(Collection $wines, string $trait): array
    {
        $values = [];
        foreach ($wines as $wine) {
            $value = $wine->profile()?->get($trait);
            if ($value !== null) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /** @param list<int> $values */
    private function spread(array $values): float
    {
        $mean = array_sum($values) / count($values);

        return sqrt(array_sum(array_map(static fn (int $value): float => ($value - $mean) ** 2, $values)) / count($values));
    }

    /**
     * Per value (a grape, a region, an aroma, ...) how many liked and disliked wines carry it. `like` lists the values that
     * are only or mostly liked, `avoid` the ones that are only or mostly disliked; values with equal counts are left out.
     *
     * @param  Collection<int, Wine>  $wines
     * @param  callable(Wine): list<string>  $pick
     * @return array{like: list<string>, avoid: list<string>}
     */
    private function tally(Collection $wines, callable $pick): array
    {
        /** @var array<string, int> $score */
        $score = [];
        foreach ($wines as $wine) {
            $weight = match ($wine->verdict) {
                Verdict::Liked => 1,
                Verdict::Disliked => -1,
                default => 0,
            };
            if ($weight === 0) {
                continue;
            }
            foreach (array_unique($pick($wine)) as $value) {
                $score[$value] = ($score[$value] ?? 0) + $weight;
            }
        }
        arsort($score);

        return [
            'like' => array_slice(array_keys(array_filter($score, static fn (int $s): bool => $s > 0)), 0, self::TOP),
            'avoid' => array_slice(array_keys(array_filter(array_reverse($score, true), static fn (int $s): bool => $s < 0)), 0, self::TOP),
        ];
    }

    /**
     * @param  Collection<int, Wine>  $liked
     * @return array{typical_cents: int|null, max_cents: int|null}
     */
    private function price(Collection $liked): array
    {
        $prices = $liked->pluck('price_cents')->filter(static fn (mixed $price): bool => is_int($price))->sort()->values()->all();
        if ($prices === []) {
            return ['typical_cents' => null, 'max_cents' => null];
        }

        return ['typical_cents' => (int) $prices[intdiv(count($prices), 2)], 'max_cents' => (int) max($prices)];
    }

    /**
     * @param  Collection<int, Wine>  $wines
     * @return list<array{id: string, name: string, producer: string|null, vintage: int|null}>
     */
    private function names(Collection $wines): array
    {
        return array_values($wines->take(20)->map(static fn (Wine $wine): array => ['id' => $wine->id, 'name' => $wine->name, 'producer' => $wine->producer, 'vintage' => $wine->vintage])->all());
    }
}
