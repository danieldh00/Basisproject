<?php

namespace App\Domains\Lists;

use Illuminate\Support\Facades\DB;

/**
 * The products a list knows (ADR 0073): the shop per product, other names for it and its pack size. The shop memory of
 * the Lijstjes add-on grew into this. Names are compared exactly (trimmed, lowercase) when you type, and after
 * normalising by ProductMatcher when a recipe sends its ingredients.
 */
final class ListCatalog
{
    private const string UNIT = '/^(g|gr|gram|kg|kilo|ml|cl|dl|l|liter|el|tl|stuk|stuks|st|blik|blikje|blikjes|pak|pakje|zak|zakje)$/iu';

    /** Fixed product name from a typed one, without an amount before or after and without brackets: "500 ml slagroom" -> "Slagroom". */
    public static function cleanName(string $raw): string
    {
        $text = trim((string) preg_replace(['/\([^()]*\)/u', '/[?!.]+$/u'], ' ', $raw));
        $tokens = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $isAmount = static fn (string $t): bool => preg_match('/^[\d.,\/]+$/', $t) === 1 || preg_match(self::UNIT, $t) === 1;
        while (count($tokens) > 1 && $isAmount($tokens[0])) {
            array_shift($tokens);
        }
        while (count($tokens) > 1 && $isAmount($tokens[count($tokens) - 1])) {
            array_pop($tokens);
        }
        $name = trim((string) preg_replace('/[?!.]+$/u', '', implode(' ', $tokens)));
        $name = $name !== '' ? $name : trim($raw);

        return mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }

    public static function normalize(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * @return list<array{id: string, name: string, aliases: list<string>, store: string|null, pack: array{quantity: float|int, unit: string}|null}>
     */
    public function products(string $listId): array
    {
        return $this->productsFor([$listId])[$listId] ?? [];
    }

    /**
     * The catalogue of several lists in two queries.
     *
     * @param  list<string>  $listIds
     * @return array<string, list<array{id: string, name: string, aliases: list<string>, store: string|null, pack: array{quantity: float|int, unit: string}|null}>>
     */
    public function productsFor(array $listIds): array
    {
        $products = ListProduct::query()->select(ListProduct::COLUMNS)->whereIn('list_id', $listIds)->orderBy('name')->get();
        $aliases = [];
        foreach (DB::table('list_product_aliases')->whereIn('product_id', $products->pluck('id'))->orderBy('alias')->get(['product_id', 'alias']) as $row) {
            $aliases[Cast::string($row->product_id)][] = Cast::string($row->alias);
        }

        $out = array_fill_keys($listIds, []);
        foreach ($products as $p) {
            $out[$p->list_id][] = [
                'id' => $p->id,
                'name' => $p->name,
                'aliases' => $aliases[$p->id] ?? [],
                'store' => $p->store_name,
                'pack' => $p->pack,
            ];
        }

        return $out;
    }

    /** The shop for a typed name: the product that knows it, or null. Remembered shop wins over nothing, never over a typed one. */
    public function storeFor(string $listId, string $name): ?string
    {
        $key = self::normalize($name);
        foreach ($this->products($listId) as $product) {
            if ($product['store'] !== null && $this->knows($product, $key)) {
                return $product['store'];
            }
        }

        return null;
    }

    /**
     * An item with a shop was added or edited: the product gets that shop and the typed name as alias, or a new product is made.
     * Returns the product id. An item name may be longer than a product name (100); the product keeps the start of it.
     */
    public function remember(string $listId, string $name, string $store): ?string
    {
        $name = mb_substr(trim($name), 0, 100);
        $key = self::normalize($name);
        if ($key === '' || trim($store) === '') {
            return null;
        }
        $products = $this->products($listId);
        $found = null;
        foreach ($products as $product) {
            if ($this->knows($product, $key)) {
                $found = $product;
                break;
            }
        }
        $found ??= array_find($products, static fn (array $p): bool => ProductMatcher::sameProduct($p['name'], $name));

        if ($found !== null) {
            ListProduct::query()->whereKey($found['id'])->update(['store_name' => $store, 'updated_at' => now()]);
            $this->addAlias($found['id'], $name);

            return $found['id'];
        }
        // Uppercasing the first letter can make a name longer (ß becomes SS).
        $clean = mb_substr(self::cleanName($name), 0, 100);
        $product = ListProduct::query()->firstOrCreate(
            ['list_id' => $listId, 'name_key' => ProductMatcher::key($clean) ?: self::normalize($clean)],
            ['name' => $clean, 'store_name' => $store],
        );
        $this->addAlias($product->id, $name);

        return $product->id;
    }

    /** Another name for a product. A name the product already answers to is not stored again. */
    public function addAlias(string $productId, string $alias): void
    {
        $alias = trim($alias);
        $key = self::normalize($alias);
        $product = ListProduct::query()->select(['id', 'name'])->find($productId);
        if ($key === '' || $product === null || self::normalize($product->name) === $key || mb_strlen($alias) > 100) {
            return;
        }
        DB::table('list_product_aliases')->insertOrIgnore(['product_id' => $productId, 'alias' => $alias, 'alias_key' => mb_substr($key, 0, 120)]);
    }

    /** @param array{name: string, aliases: list<string>} $product */
    private function knows(array $product, string $key): bool
    {
        return self::normalize($product['name']) === $key || array_any($product['aliases'], fn (string $a): bool => self::normalize($a) === $key);
    }
}
