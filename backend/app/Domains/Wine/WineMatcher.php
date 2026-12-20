<?php

namespace App\Domains\Wine;

use App\Domains\Recipe\RecipePairing;

/**
 * Scores a wine against what a dish asks of a wine (ADR 0066). Plain, explainable rules, no model call: body should match
 * the richness, acidity should keep up with the acidity of the dish, tannin suits red meat and not fish, sweetness should
 * cover spice and sweet dishes, and the kind of wine should suit the kind of food. A trait that is unknown on the wine is
 * left out and the weights of the others are scaled up, so a half-filled wine can still score. A wine without any known
 * trait scores null.
 */
final class WineMatcher
{
    private const int WEIGHT_BODY = 30;

    private const int WEIGHT_ACIDITY = 20;

    private const int WEIGHT_TANNIN = 15;

    private const int WEIGHT_SWEETNESS = 15;

    private const int WEIGHT_KIND = 20;

    /** Fit of a wine kind for the main kind of food: 1 is ideal, 0 a clash. */
    private const array KIND_FIT = [
        'red_meat' => ['red' => 1.0, 'orange' => 0.5, 'rose' => 0.4, 'white' => 0.3, 'sparkling' => 0.2, 'fortified' => 0.3, 'dessert' => 0.0],
        'white_meat' => ['white' => 1.0, 'rose' => 0.8, 'orange' => 0.8, 'sparkling' => 0.7, 'red' => 0.6, 'fortified' => 0.2, 'dessert' => 0.0],
        'fish' => ['white' => 1.0, 'sparkling' => 0.9, 'rose' => 0.6, 'orange' => 0.5, 'red' => 0.2, 'fortified' => 0.1, 'dessert' => 0.0],
        'shellfish' => ['white' => 1.0, 'sparkling' => 1.0, 'rose' => 0.6, 'orange' => 0.4, 'red' => 0.1, 'fortified' => 0.1, 'dessert' => 0.0],
        'vegetarian' => ['white' => 1.0, 'rose' => 0.9, 'sparkling' => 0.8, 'orange' => 0.8, 'red' => 0.6, 'fortified' => 0.2, 'dessert' => 0.0],
        'cheese' => ['white' => 0.8, 'red' => 0.8, 'sparkling' => 0.7, 'fortified' => 0.7, 'rose' => 0.6, 'orange' => 0.6, 'dessert' => 0.5],
        'dessert' => ['dessert' => 1.0, 'sparkling' => 0.8, 'fortified' => 0.8, 'rose' => 0.3, 'white' => 0.2, 'orange' => 0.2, 'red' => 0.1],
        'other' => ['white' => 0.7, 'red' => 0.7, 'rose' => 0.7, 'sparkling' => 0.7, 'orange' => 0.6, 'fortified' => 0.4, 'dessert' => 0.2],
    ];

    public function score(Wine $wine, RecipePairing $dish): ?WineMatch
    {
        $profile = $wine->profile();
        /** @var array<string, array{0: int, 1: float}> $parts trait => [weight, fit] */
        $parts = [];
        if ($profile !== null) {
            if ($profile->body !== null) {
                $parts['body'] = [self::WEIGHT_BODY, 1 - min(abs($profile->body - $dish->richness), 4) / 4];
            }
            if ($profile->acidity !== null) {
                $parts['acidity'] = [self::WEIGHT_ACIDITY, $profile->acidity >= $dish->acidity ? 1.0 : 1 - ($dish->acidity - $profile->acidity) / 4];
            }
            if ($profile->tannin !== null) {
                $parts['tannin'] = [self::WEIGHT_TANNIN, $this->tanninFit($profile->tannin, $dish->protein)];
            }
            if ($profile->sweetness !== null) {
                $parts['sweetness'] = [self::WEIGHT_SWEETNESS, $this->sweetnessFit($profile->sweetness, $dish)];
            }
        }
        if ($parts === []) {
            return null;
        }
        $parts['kind'] = [self::WEIGHT_KIND, self::KIND_FIT[$dish->protein][$wine->kind->value] ?? 0.3];

        $total = 0.0;
        $sum = 0;
        $good = [];
        $bad = [];
        foreach ($parts as $trait => [$weight, $fit]) {
            $total += $weight * max(0.0, min(1.0, $fit));
            $sum += $weight;
            if ($fit >= 0.8) {
                $good[] = $trait;
            } elseif ($fit < 0.5) {
                $bad[] = $trait;
            }
        }

        return new WineMatch((int) round(100 * $total / $sum), $good, $bad);
    }

    /** Red meat likes tannin; fish and shellfish clash with it; the rest tolerates a middle amount. */
    private function tanninFit(int $tannin, string $protein): float
    {
        return match ($protein) {
            'red_meat' => min($tannin, 3) / 3,
            'fish', 'shellfish' => $tannin <= 2 ? 1.0 : 1 - ($tannin - 2) / 3,
            default => $tannin <= 3 ? 1.0 : 1 - ($tannin - 3) / 2,
        };
    }

    /** The wine must be at least as sweet as the heat of the dish asks and the dish is sweet; a sweet wine with a savoury dish is a clash. */
    private function sweetnessFit(int $sweetness, RecipePairing $dish): float
    {
        $needed = max($dish->sweetness, (int) ceil($dish->spice / 2));
        $fit = $sweetness >= $needed ? 1.0 : 1 - ($needed - $sweetness) / 3;
        if ($dish->protein !== 'dessert' && $dish->sweetness <= 1 && $sweetness > 3) {
            $fit -= 0.4 * ($sweetness - 3);
        }

        return $fit;
    }
}
