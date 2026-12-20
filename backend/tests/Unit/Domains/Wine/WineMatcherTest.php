<?php

namespace Tests\Unit\Domains\Wine;

use App\Domains\Recipe\RecipePairing;
use App\Domains\Wine\Wine;
use App\Domains\Wine\WineMatcher;
use Tests\TestCase;

final class WineMatcherTest extends TestCase
{
    /** @param array<string, mixed> $attributes */
    private function wine(array $attributes): Wine
    {
        return new Wine($attributes + ['name' => 'Test', 'kind' => 'red']);
    }

    public function test_full_red_with_tannin_fits_rich_red_meat_better_than_light_white(): void
    {
        $dish = new RecipePairing(5, 3, 0, 1, 'red_meat', null);
        $red = (new WineMatcher)->score($this->wine(['kind' => 'red', 'body' => 5, 'acidity' => 3, 'tannin' => 4, 'sweetness' => 1]), $dish);
        $white = (new WineMatcher)->score($this->wine(['kind' => 'white', 'body' => 2, 'acidity' => 4, 'tannin' => 1, 'sweetness' => 2]), $dish);

        $this->assertNotNull($red);
        $this->assertNotNull($white);
        $this->assertGreaterThan(85, $red->score);
        $this->assertLessThan(60, $white->score);
        $this->assertContains('body', $red->good);
        $this->assertContains('kind', $white->bad);
    }

    public function test_tannic_red_clashes_with_fish(): void
    {
        $dish = new RecipePairing(2, 3, 0, 1, 'fish', null);
        $match = (new WineMatcher)->score($this->wine(['kind' => 'red', 'body' => 5, 'acidity' => 3, 'tannin' => 5, 'sweetness' => 1]), $dish);

        $this->assertNotNull($match);
        $this->assertLessThan(40, $match->score);
        $this->assertContains('tannin', $match->bad);
    }

    public function test_spicy_dish_asks_for_some_sweetness_and_a_sweet_wine_clashes_with_a_savoury_dish(): void
    {
        $spicy = new RecipePairing(3, 3, 4, 1, 'white_meat', null);
        $dry = (new WineMatcher)->score($this->wine(['kind' => 'white', 'body' => 3, 'acidity' => 3, 'tannin' => 1, 'sweetness' => 1]), $spicy);
        $offDry = (new WineMatcher)->score($this->wine(['kind' => 'white', 'body' => 3, 'acidity' => 3, 'tannin' => 1, 'sweetness' => 3]), $spicy);
        $savoury = new RecipePairing(3, 3, 0, 0, 'white_meat', null);
        $sweet = (new WineMatcher)->score($this->wine(['kind' => 'white', 'body' => 3, 'acidity' => 3, 'tannin' => 1, 'sweetness' => 5]), $savoury);

        $this->assertNotNull($dry);
        $this->assertNotNull($offDry);
        $this->assertNotNull($sweet);
        $this->assertGreaterThan($dry->score, $offDry->score);
        $this->assertContains('sweetness', $sweet->bad);
    }

    public function test_unknown_traits_are_left_out_and_a_wine_without_any_scores_null(): void
    {
        $dish = new RecipePairing(5, 3, 0, 1, 'red_meat', null);

        $partial = (new WineMatcher)->score($this->wine(['kind' => 'red', 'body' => 5]), $dish);
        $this->assertNotNull($partial);
        $this->assertSame(100, $partial->score);
        $this->assertNull((new WineMatcher)->score($this->wine(['kind' => 'red']), $dish));
    }
}
