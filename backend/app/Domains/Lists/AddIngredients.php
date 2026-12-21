<?php

namespace App\Domains\Lists;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Naar lijstje": puts the ingredients of a recipe on a list (ADR 0073, replaces the call to the add-on of ADR 0063).
 * Same rules as the add-on had: "Naam (hoeveelheid)", the same product is never on the list twice (a ticked one is put
 * back instead), and the shop comes from the product, the name match or a default per category. The list is locked
 * while this runs, so a double tap adds nothing twice.
 */
final class AddIngredients
{
    public function __construct(
        private readonly ListCatalog $catalog,
        private readonly ProductMatcher $matcher,
        private readonly ListNotifier $notifier,
    ) {}

    /**
     * @param  list<array{name: string, quantity: float|null, unit: string|null, product_id: string|null}>  $items
     * @return array{list: string, added: list<string>, reopened: list<string>, skipped: list<array{name: string, existing: string}>, stores: array<string, string>, matches: array<string, array{product_id: string|null, store: string|null}>}
     */
    public function run(User $user, TodoList $list, array $items, ?string $source): array
    {
        $result = DB::transaction(function () use ($list, $items, $source): array {
            DB::table('lists')->where('id', $list->id)->lockForUpdate()->value('id');
            $products = $this->catalog->products($list->id);
            $byId = [];
            foreach ($items as $i => $item) {
                if ($item['product_id'] === null) {
                    continue;
                }
                $found = array_find($products, static fn (array $p): bool => $p['id'] === $item['product_id']);
                if ($found === null) {
                    throw ValidationException::withMessages(["items.{$i}.product_id" => 'unknown product']);
                }
                $byId[$item['product_id']] = $found;
            }
            /** @var list<string> $storeNames */
            $storeNames = DB::table('list_stores')->where('list_id', $list->id)->orderBy('position')->pluck('name')->all();

            $open = [];
            $done = [];
            foreach (ListItem::query()->select(ListItem::COLUMNS)->where('list_id', $list->id)->orderBy('position')->get() as $existing) {
                $key = ItemText::key($existing->name);
                if ($key === '') {
                    continue;
                }
                if ($existing->status === 'done') {
                    $done[$key] = $existing;
                } else {
                    $open[$key] ??= $existing;
                }
            }
            $position = Cast::float(ListItem::query()->where('list_id', $list->id)->max('position'));
            $result = ['list' => $list->id, 'added' => [], 'reopened' => [], 'skipped' => [], 'stores' => [], 'matches' => []];

            foreach ($items as $item) {
                $product = $item['product_id'] !== null ? ($byId[$item['product_id']] ?? null) : $this->matcher->match($item['name'], $products)['product'];
                $name = $item['product_id'] !== null && $product !== null ? $product['name'] : $item['name'];
                $text = ItemText::item($name, $item['quantity'], $item['unit']);
                if ($text === null) {
                    continue;
                }
                $key = ItemText::key($text);
                if (isset($open[$key])) {
                    $result['skipped'][] = ['name' => $text, 'existing' => $open[$key]->name];

                    continue;
                }
                $store = ProductMatcher::resolveStore($product['store'] ?? null, $storeNames) ?? ($product['store'] ?? null) ?? ProductMatcher::defaultStore($name, $storeNames);
                $old = $done[$key] ?? null;
                if ($old !== null) {
                    // A reopened item keeps its shop; only one without a shop gets one.
                    $store = $old->store_name ?? $store;
                    $old->update(['name' => $text, 'status' => 'open', 'completed_at' => null, 'store_name' => $store, 'version' => $old->version + 1]);
                    unset($done[$key]);
                    $result['reopened'][] = $text;
                    $open[$key] = $old;
                } else {
                    $position += 1000;
                    $open[$key] = ListItem::query()->create([
                        'list_id' => $list->id, 'name' => $text, 'store_name' => $store, 'status' => 'open', 'position' => $position,
                        'product_id' => $product['id'] ?? null, 'source' => $source,
                    ]);
                    $result['added'][] = $text;
                }
                if ($store !== null) {
                    $result['stores'][$text] = $store;
                }
                $result['matches'][$text] = ['product_id' => $product['id'] ?? null, 'store' => $store];
                // The product chosen for this recipe name is remembered as another name for it.
                if ($item['product_id'] !== null && ! ProductMatcher::sameProduct($product['name'] ?? '', $item['name'])) {
                    $this->catalog->addAlias($item['product_id'], $item['name']);
                }
            }

            return $result;
        });

        $this->notifier->notify($user, [$list->id => ['added' => count($result['added']), 'completed' => 0, 'reopened' => count($result['reopened']), 'removed' => 0, 'edited' => 0]]);

        return $result;
    }
}
