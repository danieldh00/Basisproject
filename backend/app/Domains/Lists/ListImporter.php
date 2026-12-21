<?php

namespace App\Domains\Lists;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One-off, repeatable import of the export of the Home Assistant add-on (ADR 0073, `docs/OVERDRACHT-DASHBOARD.md` of the
 * Lijstjes repo, "export-lijstjes.js"). A list is found again by its Home Assistant entity id, so the import can run again
 * until the switch-over; a list that already exists is only replaced with `$replace`, because after the switch the
 * dashboard is the truth. Shop names that differ only in case are merged ("slager" and "Slager" become "Slager").
 */
final class ListImporter
{
    private const string STORE_PREFIX = '🏪 ';

    public function __construct(private readonly ListCatalog $catalog) {}

    /**
     * @param  array<string, mixed>  $export  decoded output of export-lijstjes.js
     * @return list<string> one line per list: what happened
     */
    public function import(array $export, User $owner, bool $replace = false): array
    {
        $ha = Cast::map(is_array($export['ha'] ?? null) ? $export['ha'] : []);
        $data = Cast::map(is_array($export['data'] ?? null) ? $export['data'] : []);
        /** @var list<array<string, mixed>> $haLists */
        $haLists = array_values(array_filter(is_array($ha['lists'] ?? null) ? $ha['lists'] : [], 'is_array'));
        $items = Cast::map(is_array($ha['items'] ?? null) ? $ha['items'] : []);
        $order = array_values(array_filter(is_array($data['listOrder'] ?? null) ? $data['listOrder'] : [], 'is_string'));
        $settings = Cast::map(is_array($data['listSettings'] ?? null) ? $data['listSettings'] : []);

        // Saved order first, the others behind it in the order Home Assistant gave them.
        usort($haLists, static function (array $a, array $b) use ($order): int {
            $ia = array_search($a['entity_id'] ?? '', $order, true);
            $ib = array_search($b['entity_id'] ?? '', $order, true);

            return ($ia === false ? PHP_INT_MAX : $ia) <=> ($ib === false ? PHP_INT_MAX : $ib);
        });

        $report = [];
        foreach ($haLists as $position => $row) {
            $entity = is_string($row['entity_id'] ?? null) ? $row['entity_id'] : '';
            if ($entity === '') {
                continue;
            }
            $existing = TodoList::query()->select(['id'])->where('ha_entity_id', $entity)->first();
            if ($existing !== null && ! $replace) {
                $report[] = "{$entity}: bestaat al, overgeslagen (gebruik --replace om opnieuw te importeren)";

                continue;
            }
            $report[] = DB::transaction(fn (): string => $this->importList($owner, $entity, is_string($row['name'] ?? null) ? $row['name'] : $entity, $position, $existing, (is_array($items[$entity] ?? null) ? $items[$entity] : []), $data, $settings));
        }

        return $report;
    }

    /**
     * @param  array<mixed>  $haItems
     * @param  array<string, mixed>  $data
     * @param  array<mixed>  $settings
     */
    private function importList(User $owner, string $entity, string $name, int $position, ?TodoList $existing, array $haItems, array $data, array $settings): string
    {
        if ($existing !== null) {
            $existing->delete();
        }
        $stores = $this->forEntity($data['stores'] ?? null, $entity);
        $templates = $this->forEntity($data['templates'] ?? null, $entity);
        $enabled = is_array($settings[$entity] ?? null) ? $settings[$entity] : [];
        $list = TodoList::query()->create([
            'owner_id' => $owner->id,
            'name' => mb_substr($name, 0, 80),
            'position' => $position,
            // Without a saved setting a list that already has shops or templates keeps using them (add-on pitfall 10).
            'templates_enabled' => ($enabled['templatesEnabled'] ?? $templates !== []) === true,
            'stores_enabled' => ($enabled['storesEnabled'] ?? $stores !== []) === true,
            'ha_entity_id' => $entity,
        ]);

        // One spelling per shop: the first variant seen, with a capital letter.
        $canonical = [];
        $canon = static function (?string $store) use (&$canonical): ?string {
            $store = $store === null ? '' : trim($store);
            if ($store === '') {
                return null;
            }

            return $canonical[mb_strtolower($store)] ??= mb_strtoupper(mb_substr($store, 0, 1)).mb_substr($store, 1);
        };
        foreach ($stores as $i => $store) {
            $shop = $canon(is_string($store['name'] ?? null) ? $store['name'] : null);
            if ($shop !== null && ! DB::table('list_stores')->where('list_id', $list->id)->whereRaw('lower(name) = ?', [mb_strtolower($shop)])->exists()) {
                DB::table('list_stores')->insert(['id' => (string) Str::uuid7(), 'list_id' => $list->id, 'name' => mb_substr($shop, 0, 60), 'position' => $i, 'created_at' => $this->time($store['createdAt'] ?? null)]);
            }
        }

        $count = 0;
        foreach (array_values($haItems) as $i => $raw) {
            if (! is_array($raw) || ! is_string($raw['summary'] ?? null) || trim($raw['summary']) === '') {
                continue;
            }
            [$store, $note] = $this->splitDescription(is_string($raw['description'] ?? null) ? $raw['description'] : '');
            $store = $canon($store);
            $done = ($raw['status'] ?? '') === 'completed';
            ListItem::query()->create([
                'list_id' => $list->id,
                'name' => mb_substr(trim($raw['summary']), 0, 200),
                'note' => mb_substr($note, 0, 2000),
                'store_name' => $store !== null ? mb_substr($store, 0, 60) : null,
                'status' => $done ? 'done' : 'open',
                'position' => ($i + 1) * 1000,
                'due_date' => $this->date($raw['due'] ?? null),
                'completed_at' => $done ? $this->time($raw['completed'] ?? null) : null,
            ]);
            $count++;
        }

        foreach ($templates as $template) {
            $id = (string) Str::uuid7();
            DB::table('list_templates')->insert(['id' => $id, 'list_id' => $list->id, 'name' => mb_substr(is_string($template['name'] ?? null) ? $template['name'] : 'Sjabloon', 0, 60), 'created_at' => $this->time($template['createdAt'] ?? null)]);
            $names = array_values(array_filter(is_array($template['items'] ?? null) ? $template['items'] : [], 'is_string'));
            foreach ($names as $p => $itemName) {
                DB::table('list_template_items')->insert(['template_id' => $id, 'position' => $p, 'name' => mb_substr($itemName, 0, 200)]);
            }
        }

        $products = 0;
        foreach ($this->forEntity($data['itemStoreMemory'] ?? null, $entity) as $memory) {
            $itemKey = is_string($memory['itemKey'] ?? null) ? $memory['itemKey'] : '';
            $productName = is_string($memory['name'] ?? null) && $memory['name'] !== '' ? $memory['name'] : ListCatalog::cleanName($itemKey);
            if (trim($productName) === '') {
                continue;
            }
            $store = $canon(is_string($memory['store'] ?? null) ? $memory['store'] : null);
            $id = $store !== null ? $this->catalog->remember($list->id, $productName, $store) : null;
            if ($id === null) {
                $id = ListProduct::query()->firstOrCreate(
                    ['list_id' => $list->id, 'name_key' => ProductMatcher::key($productName) ?: mb_strtolower($productName)],
                    ['name' => mb_substr($productName, 0, 100)],
                )->id;
            }
            foreach ([$itemKey, ...(is_array($memory['aliases'] ?? null) ? $memory['aliases'] : [])] as $alias) {
                if (is_string($alias)) {
                    $this->catalog->addAlias($id, $alias);
                }
            }
            if (is_array($memory['pack'] ?? null)) {
                ListProduct::query()->whereKey($id)->update(['pack' => json_encode($memory['pack'])]);
            }
            $products++;
        }

        foreach ($this->forEntity($data['itemHistory'] ?? null, $entity) as $entry) {
            if (is_string($entry['summary'] ?? null) && trim($entry['summary']) !== '') {
                DB::table('list_item_history')->upsert(
                    [['list_id' => $list->id, 'item_key' => mb_substr(mb_strtolower(trim($entry['summary'])), 0, 200), 'summary' => mb_substr(trim($entry['summary']), 0, 200), 'use_count' => max(1, Cast::int($entry['count'] ?? 1)), 'last_used_at' => $this->time($entry['lastUsed'] ?? null)]],
                    ['list_id', 'item_key'],
                    ['use_count', 'last_used_at'],
                );
            }
        }

        return "{$entity}: {$count} items, ".count($stores).' winkels, '.count($templates)." sjablonen, {$products} producten";
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function forEntity(mixed $rows, string $entity): array
    {
        if (! is_array($rows)) {
            return [];
        }

        /** @var list<array<string, mixed>> $filtered */
        $filtered = array_values(array_filter($rows, static fn (mixed $r): bool => is_array($r) && ($r['entity_id'] ?? null) === $entity));

        return $filtered;
    }

    /**
     * The shop is the first line of the Home Assistant description when it starts with the shop emoji; the rest is the note.
     *
     * @return array{0: string|null, 1: string}
     */
    private function splitDescription(string $description): array
    {
        $lines = explode("\n", $description, 2);
        if (str_starts_with($lines[0], self::STORE_PREFIX)) {
            return [trim(mb_substr($lines[0], mb_strlen(self::STORE_PREFIX))), trim($lines[1] ?? '')];
        }

        return [null, trim($description)];
    }

    /** An ISO time, an epoch in milliseconds, the anonymised "-3d" (three days ago) or now. */
    private function time(mixed $value): CarbonImmutable
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return CarbonImmutable::createFromTimestampMs((int) $value);
        }
        if (is_string($value) && preg_match('/^-(\d+)d$/', $value, $m) === 1) {
            return CarbonImmutable::now()->subDays((int) $m[1]);
        }
        if (is_string($value) && $value !== '') {
            try {
                return CarbonImmutable::parse($value);
            } catch (\Throwable) {
                // Falls through to now.
            }
        }

        return CarbonImmutable::now();
    }

    /** Only the date counts (decision Daniël 2026-12-21): a due time from Home Assistant is dropped. */
    private function date(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return $this->time($value)->format('Y-m-d');
    }
}
