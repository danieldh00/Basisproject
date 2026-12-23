<?php

namespace App\Domains\Lists;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Applies one mutation from the offline write queue (ADR 0073). Every mutation names only what it changes, so two phones
 * that edit different fields of one item never overwrite each other; for the same field the last one wins. A mutation on
 * something that is gone (or that the user may not touch) is `dropped`: it leaves the queue instead of failing for ever.
 * Counts per list of what changed are kept for the push message.
 */
final class ListWriter
{
    /** Closest two positions may be before the list is renumbered. */
    private const float MIN_GAP = 0.001;

    /** @var array<string, array{added: int, completed: int, reopened: int, removed: int, edited: int}> */
    private array $changes = [];

    public function __construct(
        private readonly ListAccess $access,
        private readonly ListCatalog $catalog,
        private readonly ListHistory $history,
    ) {}

    /** @return array<string, array{added: int, completed: int, reopened: int, removed: int, edited: int}> */
    public function changes(): array
    {
        return $this->changes;
    }

    /**
     * @param  array<string, mixed>  $mutation
     * @return array{status: string, reason?: string}
     */
    public function apply(User $user, array $mutation): array
    {
        $type = is_string($mutation['type'] ?? null) ? $mutation['type'] : '';
        $rules = match ($type) {
            'create_list' => ['list_id' => 'required|uuid', 'name' => 'required|string|max:80'],
            'rename_list' => ['list_id' => 'required|uuid', 'name' => 'required|string|max:80'],
            'delete_list', 'clear_completed' => ['list_id' => 'required|uuid'],
            'add_item' => ['item_id' => 'required|uuid', 'list_id' => 'required|uuid', 'name' => 'required|string|max:200', 'note' => 'nullable|string|max:2000', 'store' => 'nullable|string|max:60', 'due_date' => 'nullable|date_format:Y-m-d', 'source' => 'nullable|string|max:100'],
            'update_item' => ['item_id' => 'required|uuid', 'name' => 'sometimes|string|max:200', 'note' => 'sometimes|nullable|string|max:2000', 'store' => 'sometimes|nullable|string|max:60', 'due_date' => 'sometimes|nullable|date_format:Y-m-d', 'status' => 'sometimes|in:open,done'],
            'remove_item' => ['item_id' => 'required|uuid'],
            'move_item' => ['item_id' => 'required|uuid', 'after_id' => 'nullable|uuid'],
            default => null,
        };
        if ($rules === null) {
            return ['status' => 'dropped', 'reason' => 'unknown_type'];
        }
        $validator = Validator::make($mutation, $rules);
        if ($validator->fails()) {
            return ['status' => 'dropped', 'reason' => 'invalid'];
        }
        /** @var array<string, mixed> $data */
        $data = $validator->validated();

        return match ($type) {
            'create_list' => $this->createList($user, $data),
            'rename_list' => $this->withList($user, $data, fn (TodoList $list) => $list->update(['name' => trim($this->str($data, 'name'))])),
            'delete_list' => $this->deleteList($user, $data),
            'clear_completed' => $this->withList($user, $data, fn (TodoList $list) => $this->clearCompleted($list)),
            'add_item' => $this->addItem($user, $data),
            'update_item' => $this->updateItem($user, $data),
            'remove_item' => $this->removeItem($user, $data),
            default => $this->moveItem($user, $data),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: string, reason?: string}
     */
    private function createList(User $user, array $data): array
    {
        $id = $this->str($data, 'list_id');
        if (TodoList::query()->whereKey($id)->exists()) {
            return ['status' => 'ok'];
        }
        $position = Cast::int(TodoList::query()->where('owner_id', $user->id)->max('position')) + 1;
        TodoList::query()->create(['id' => $id, 'owner_id' => $user->id, 'name' => trim($this->str($data, 'name')), 'position' => $position]);

        return ['status' => 'ok'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: string, reason?: string}
     */
    private function deleteList(User $user, array $data): array
    {
        $list = $this->access->find($user, $this->str($data, 'list_id'));
        if ($list === null || ! $this->access->canManage($user, $list)) {
            return ['status' => 'dropped', 'reason' => 'gone'];
        }
        $list->delete();

        return ['status' => 'ok'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  callable(TodoList): mixed  $do
     * @return array{status: string, reason?: string}
     */
    private function withList(User $user, array $data, callable $do): array
    {
        $list = $this->access->find($user, $this->str($data, 'list_id'));
        if ($list === null) {
            return ['status' => 'dropped', 'reason' => 'gone'];
        }
        $do($list);

        return ['status' => 'ok'];
    }

    private function clearCompleted(TodoList $list): void
    {
        $count = Cast::int(ListItem::query()->where('list_id', $list->id)->where('status', 'done')->delete());
        $this->count($list->id, 'removed', $count);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: string, reason?: string}
     */
    private function addItem(User $user, array $data): array
    {
        $list = $this->access->find($user, $this->str($data, 'list_id'));
        if ($list === null) {
            return ['status' => 'dropped', 'reason' => 'gone'];
        }
        if (ListItem::query()->whereKey($this->str($data, 'item_id'))->exists()) {
            return ['status' => 'ok'];
        }
        $name = trim($this->str($data, 'name'));
        $store = $this->storeName($list->id, $data['store'] ?? null);
        ListItem::query()->create([
            'id' => $this->str($data, 'item_id'),
            'list_id' => $list->id,
            'name' => $name,
            'note' => trim($this->str($data, 'note')),
            'store_name' => $store,
            'status' => 'open',
            'position' => Cast::float(ListItem::query()->where('list_id', $list->id)->max('position')) + 1000,
            'due_date' => $data['due_date'] ?? null,
            'source' => $data['source'] ?? null,
        ]);
        $this->history->bump($list->id, $name);
        if ($store !== null) {
            $this->catalog->remember($list->id, $name, $store);
        }
        $this->count($list->id, 'added');

        return ['status' => 'ok'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: string, reason?: string}
     */
    private function updateItem(User $user, array $data): array
    {
        $item = $this->item($user, $this->str($data, 'item_id'));
        if ($item === null) {
            return ['status' => 'dropped', 'reason' => 'gone'];
        }
        $change = [];
        $kind = 'edited';
        if (array_key_exists('name', $data)) {
            $change['name'] = trim($this->str($data, 'name'));
        }
        if (array_key_exists('note', $data)) {
            $change['note'] = trim($this->str($data, 'note'));
        }
        if (array_key_exists('store', $data)) {
            $change['store_name'] = $this->storeName($item->list_id, $data['store']);
        }
        if (array_key_exists('due_date', $data)) {
            $change['due_date'] = $data['due_date'];
        }
        if (array_key_exists('status', $data) && $data['status'] !== $item->status) {
            $change['status'] = $data['status'];
            $change['completed_at'] = $data['status'] === 'done' ? now() : null;
            $kind = $data['status'] === 'done' ? 'completed' : 'reopened';
        }
        if ($change === []) {
            return ['status' => 'ok'];
        }
        $change['version'] = $item->version + 1;
        $item->update($change);
        if (isset($change['store_name'])) {
            $this->catalog->remember($item->list_id, $item->name, (string) $change['store_name']);
        }
        $this->count($item->list_id, $kind);

        return ['status' => 'ok'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: string, reason?: string}
     */
    private function removeItem(User $user, array $data): array
    {
        $item = $this->item($user, $this->str($data, 'item_id'));
        if ($item === null) {
            return ['status' => 'dropped', 'reason' => 'gone'];
        }
        $item->delete();
        $this->count($item->list_id, 'removed');

        return ['status' => 'ok'];
    }

    /**
     * Puts the item behind `after_id` (or first when null). The position is the middle of its new neighbours; only when
     * those are too close together (after many moves to the same place) the list is renumbered first.
     *
     * @param  array<string, mixed>  $data
     * @return array{status: string, reason?: string}
     */
    private function moveItem(User $user, array $data): array
    {
        $item = $this->item($user, $this->str($data, 'item_id'));
        if ($item === null) {
            return ['status' => 'dropped', 'reason' => 'gone'];
        }
        $afterId = isset($data['after_id']) && is_string($data['after_id']) ? $data['after_id'] : null;
        $others = ListItem::query()->select(['id', 'position'])->where('list_id', $item->list_id)->whereKeyNot($item->id);
        $after = $afterId !== null ? (clone $others)->whereKey($afterId)->first() : null;
        if ($after !== null) {
            $next = (clone $others)->where('position', '>', $after->position)->min('position');
            if ($next !== null && Cast::float($next) - $after->position < self::MIN_GAP) {
                $this->renumber($item->list_id);
                $after = (clone $others)->whereKey($after->id)->firstOrFail();
                $next = (clone $others)->where('position', '>', $after->position)->min('position');
            }
            $position = $next === null ? $after->position + 1000 : ($after->position + Cast::float($next)) / 2;
        } else {
            $first = (clone $others)->min('position');
            $position = $first === null ? 1000.0 : Cast::float($first) - 1000;
        }
        $item->update(['position' => $position, 'version' => $item->version + 1]);

        return ['status' => 'ok'];
    }

    /** Spreads the positions of a list again, 1000 apart, in the order they have now. */
    private function renumber(string $listId): void
    {
        DB::update(
            'UPDATE list_items SET position = ranked.place * 1000 FROM (SELECT id, row_number() OVER (ORDER BY position, created_at, id) AS place FROM list_items WHERE list_id = ?) AS ranked WHERE list_items.id = ranked.id',
            [$listId],
        );
    }

    private function item(User $user, string $id): ?ListItem
    {
        $item = ListItem::query()->select(ListItem::COLUMNS)->find($id);
        if ($item === null || $this->access->find($user, $item->list_id) === null) {
            return null;
        }

        return $item;
    }

    /** The shop in the spelling of the list's shops when it is one of them ("slager" -> "Slager"); null when empty. */
    private function storeName(string $listId, mixed $raw): ?string
    {
        $name = is_string($raw) ? trim($raw) : '';
        if ($name === '') {
            return null;
        }
        /** @var list<string> $known */
        $known = DB::table('list_stores')->where('list_id', $listId)->pluck('name')->all();

        return ProductMatcher::resolveStore($name, $known) ?? $name;
    }

    /** @param 'added'|'completed'|'reopened'|'removed'|'edited' $kind */
    private function count(string $listId, string $kind, int $by = 1): void
    {
        $this->changes[$listId] ??= ['added' => 0, 'completed' => 0, 'reopened' => 0, 'removed' => 0, 'edited' => 0];
        $this->changes[$listId][$kind] += $by;
    }

    /** @param array<string, mixed> $data */
    private function str(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : '';
    }
}
