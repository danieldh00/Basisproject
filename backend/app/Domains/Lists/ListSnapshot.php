<?php

namespace App\Domains\Lists;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Everything a phone needs to work with the lists, in one answer (ADR 0073): lists, items, shops, templates, suggestions
 * and the product catalogue per list. The data is small (a household's lists), and one snapshot keeps the offline copy
 * simple: the phone replaces its copy with it except for what still waits in its queue.
 */
final class ListSnapshot
{
    private const int HISTORY_PER_LIST = 400;

    public function __construct(private readonly ListAccess $access, private readonly ListCatalog $catalog) {}

    /** @return array<string, mixed> */
    public function build(User $user): array
    {
        $lists = $this->access->lists($user)->orderBy('position')->orderBy('created_at')->get();
        /** @var list<string> $ids */
        $ids = array_values($lists->map(static fn (TodoList $l): string => $l->id)->all());

        $members = [];
        foreach (DB::table('list_members')->whereIn('list_id', $ids)->get(['list_id', 'user_id']) as $row) {
            $members[Cast::string($row->list_id)][] = Cast::string($row->user_id);
        }
        // Every list has a row of items, also an empty one: the phone adds to it before the server answers.
        $items = array_fill_keys($ids, []);
        foreach (ListItem::query()->select(ListItem::COLUMNS)->whereIn('list_id', $ids)->orderBy('position')->get() as $item) {
            $items[$item->list_id][] = [
                'id' => $item->id,
                'name' => $item->name,
                'note' => $item->note,
                'store' => $item->store_name,
                'status' => $item->status,
                'position' => $item->position,
                'due_date' => $item->due_date?->format('Y-m-d'),
                'completed_at' => $item->completed_at?->toIso8601String(),
                'version' => $item->version,
            ];
        }
        $stores = [];
        foreach (DB::table('list_stores')->whereIn('list_id', $ids)->orderBy('position')->orderBy('created_at')->get(['id', 'list_id', 'name']) as $row) {
            $stores[Cast::string($row->list_id)][] = ['id' => Cast::string($row->id), 'name' => Cast::string($row->name)];
        }
        $templateItems = [];
        foreach (DB::table('list_template_items')->orderBy('position')->get(['template_id', 'name']) as $row) {
            $templateItems[Cast::string($row->template_id)][] = Cast::string($row->name);
        }
        $templates = [];
        foreach (DB::table('list_templates')->whereIn('list_id', $ids)->orderBy('created_at')->get(['id', 'list_id', 'name']) as $row) {
            $templates[Cast::string($row->list_id)][] = ['id' => Cast::string($row->id), 'name' => Cast::string($row->name), 'items' => $templateItems[Cast::string($row->id)] ?? []];
        }
        $history = [];
        foreach (DB::table('list_item_history')->whereIn('list_id', $ids)->orderByDesc('use_count')->orderByDesc('last_used_at')->get(['list_id', 'summary', 'use_count', 'last_used_at']) as $row) {
            $key = Cast::string($row->list_id);
            if (count($history[$key] ?? []) < self::HISTORY_PER_LIST) {
                $history[$key][] = ['name' => Cast::string($row->summary), 'count' => Cast::int($row->use_count), 'last_used' => Cast::string($row->last_used_at)];
            }
        }

        $products = $this->catalog->productsFor($ids);

        $out = [];
        foreach ($lists as $list) {
            $listItems = $items[$list->id] ?? [];
            $done = count(array_filter($listItems, static fn (array $i): bool => $i['status'] === 'done'));
            $out[] = [
                'id' => $list->id,
                'name' => $list->name,
                'position' => $list->position,
                'templates_enabled' => $list->templates_enabled,
                'stores_enabled' => $list->stores_enabled,
                'owner_id' => $list->owner_id,
                'can_manage' => $this->access->canManage($user, $list),
                'shared_with' => $members[$list->id] ?? [],
                'open_count' => count($listItems) - $done,
                'done_count' => $done,
            ];
        }

        return [
            'lists' => $out,
            'items' => (object) $items,
            'stores' => (object) $stores,
            'templates' => (object) $templates,
            'history' => (object) $history,
            'products' => (object) $products,
            'synced_at' => now()->toIso8601String(),
        ];
    }
}
