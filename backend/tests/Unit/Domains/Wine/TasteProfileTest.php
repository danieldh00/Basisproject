<?php

namespace Tests\Unit\Domains\Wine;

use App\Domains\Wine\TasteProfile;
use App\Domains\Wine\Wine;
use Illuminate\Support\Collection;
use Tests\TestCase;

final class TasteProfileTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function wine(string $verdict, array $attributes = []): Wine
    {
        return new Wine($attributes + ['name' => 'W', 'kind' => 'red', 'verdict' => $verdict, 'grapes' => [], 'aromas' => [], 'impressions' => []]);
    }

    public function test_no_profile_under_three_rated_wines_and_preliminary_under_eight(): void
    {
        $profile = new TasteProfile;

        $this->assertSame('none', $profile->build(new Collection([$this->wine('liked'), $this->wine('liked')]))['confidence']);
        $this->assertSame('preliminary', $profile->build(new Collection(array_fill(0, 3, $this->wine('liked'))))['confidence']);
        $this->assertSame('reliable', $profile->build(new Collection(array_fill(0, 8, $this->wine('liked'))))['confidence']);
    }

    public function test_traits_grapes_and_regions_follow_the_verdicts(): void
    {
        $wines = new Collection([
            $this->wine('liked', ['body' => 2, 'tannin' => 2, 'oak' => 1, 'grapes' => ['Merlot'], 'country' => 'Spanje', 'price_cents' => 900, 'would_rebuy' => true]),
            $this->wine('liked', ['body' => 3, 'tannin' => 2, 'oak' => 1, 'grapes' => ['Merlot', 'Garnacha'], 'country' => 'Spanje', 'price_cents' => 1500]),
            $this->wine('disliked', ['kind' => 'white', 'body' => 4, 'oak' => 5, 'grapes' => ['Chardonnay'], 'country' => 'Frankrijk']),
            $this->wine('ok', ['grapes' => ['Merlot']]),
        ]);

        $taste = (new TasteProfile)->build($wines);

        $this->assertSame(4, $taste['based_on']);
        $this->assertSame([2, 1, 1], [$taste['liked'], $taste['ok'], $taste['disliked']]);
        $traits = array_column($taste['traits'], null, 'trait');
        $this->assertSame(2.5, $traits['body']['liked']);
        $this->assertSame(4.0, $traits['body']['disliked']);
        $this->assertTrue($traits['oak']['consistent']);
        $this->assertSame(['Merlot', 'Garnacha'], $taste['grapes']['like']);
        $this->assertSame(['Chardonnay'], $taste['grapes']['avoid']);
        $this->assertSame(['Spanje'], $taste['regions']['like']);
        $this->assertSame(1500, $taste['price']['typical_cents']);
        $this->assertSame(1500, $taste['price']['max_cents']);
        $this->assertCount(1, $taste['buy']);
        $this->assertCount(1, $taste['skip']);
    }
}
