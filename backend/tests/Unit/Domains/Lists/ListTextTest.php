<?php

namespace Tests\Unit\Domains\Lists;

use App\Domains\Lists\ItemText;
use App\Domains\Lists\ListCatalog;
use App\Domains\Lists\ProductMatcher;
use PHPUnit\Framework\TestCase;

/** The notation and the matcher ported from the Lijstjes add-on (ADR 0073): the same answers as there. */
final class ListTextTest extends TestCase
{
    public function test_quantities_read_like_on_a_shopping_list(): void
    {
        $this->assertSame('2', ItemText::quantity(2.0));
        $this->assertSame('1/2', ItemText::quantity(0.5));
        $this->assertSame('1 1/2', ItemText::quantity(1.5));
        $this->assertSame('2,4', ItemText::quantity(2.4));
        $this->assertSame('1/3', ItemText::quantity(0.333));
        $this->assertSame('', ItemText::quantity(0.0));
    }

    public function test_item_text_and_key(): void
    {
        $this->assertSame('Gehakt (500 g)', ItemText::item('gehakt', 500, 'g'));
        $this->assertSame('Rode peper (1/2 stuks)', ItemText::item('rode peper', 0.5, 'stuks'));
        $this->assertSame('Zout (snufje)', ItemText::item('zout', null, 'snufje'));
        $this->assertSame('Zout', ItemText::item('zout', null, null));
        $this->assertNull(ItemText::item('  ', 1, null));
        $this->assertSame('gehakt', ItemText::key('Gehakt (500 g)'));
        $this->assertSame('melk', ItemText::key(' Melk '));
    }

    public function test_the_matcher_finds_the_product_step_by_step(): void
    {
        $products = [
            ['id' => 'a', 'name' => 'Champignons', 'aliases' => []],
            ['id' => 'b', 'name' => 'Rode wijn', 'aliases' => ['Merlot']],
            ['id' => 'c', 'name' => 'Tomaat', 'aliases' => []],
        ];
        $matcher = new ProductMatcher;
        $this->assertSame(['a', 'core'], $this->idAndHow($matcher->match('Kastanjechampignons (150 g)', $products)));
        $this->assertSame(['b', 'name'], $this->idAndHow($matcher->match('Stevige droge rode wijn', $products)));
        $this->assertSame(['b', 'alias'], $this->idAndHow($matcher->match('merlot', $products)));
        $this->assertSame(['c', 'name'], $this->idAndHow($matcher->match('Tomaten', $products)));
        $this->assertSame([null, 'none'], $this->idAndHow($matcher->match('Zwarte peper', $products)));
        // Two products with the same core word: doubt means no match.
        $two = [['id' => 'x', 'name' => 'Rode peper', 'aliases' => []], ['id' => 'y', 'name' => 'Zwarte peper', 'aliases' => []]];
        $this->assertSame([null, 'ambiguous'], $this->idAndHow($matcher->match('Peper', $two)));
    }

    public function test_default_shops_follow_the_category(): void
    {
        $shops = ['slager', 'Saleh', 'Nettorama'];
        $this->assertSame('Saleh', ProductMatcher::defaultStore('Kipdijen (500 g)', $shops));
        $this->assertSame('slager', ProductMatcher::defaultStore('Varkensschouder', $shops));
        $this->assertSame('Nettorama', ProductMatcher::defaultStore('Ui', $shops));
        $this->assertNull(ProductMatcher::defaultStore('Ui', ['Albert Heijn']));
        $this->assertSame('Nettorama', ProductMatcher::defaultStore('Kippenbouillon', $shops), 'bouillon is plain supermarket stock');
    }

    public function test_product_names_are_cleaned(): void
    {
        $this->assertSame('Slagroom', ListCatalog::cleanName('500 ml slagroom'));
        $this->assertSame('Wortel', ListCatalog::cleanName('Wortel 3'));
        $this->assertSame('Kwark', ListCatalog::cleanName('kwark?'));
    }

    /**
     * @param  array{product: array{id: string}|null, how: string}  $result
     * @return array{0: string|null, 1: string}
     */
    private function idAndHow(array $result): array
    {
        return [$result['product']['id'] ?? null, $result['how']];
    }
}
