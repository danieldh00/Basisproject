<?php

namespace App\Domains\Lists;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * People who get every list of the dashboard owner by default (ADR 0073), kept in app_settings. It only fills
 * `list_members`, so rights stay in one place and one list can still be unshared afterwards. Lists of other accounts are
 * never shared this way.
 */
final class DefaultSharing
{
    private const string KEY = 'lists_shared_by_default';

    /** @return list<string> */
    public function userIds(): array
    {
        $raw = DB::table('app_settings')->where('key', self::KEY)->value('value');
        $ids = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
    }

    /**
     * Stores who sees everything. Someone new gets all existing lists of the owner; someone taken off keeps the lists
     * they have (unshare those per list) and gets no new ones.
     *
     * @param  list<string>  $userIds
     */
    public function save(User $owner, array $userIds): void
    {
        DB::transaction(function () use ($owner, $userIds): void {
            $new = array_values(array_diff($userIds, $this->userIds()));
            DB::table('app_settings')->upsert(
                [['id' => (string) Str::uuid7(), 'key' => self::KEY, 'value' => json_encode($userIds), 'updated_by' => $owner->id, 'updated_at' => now()]],
                ['key'],
                ['value', 'updated_by', 'updated_at'],
            );
            /** @var list<string> $lists */
            $lists = TodoList::query()->where('owner_id', $owner->id)->pluck('id')->all();
            $this->share($lists, $new);
        });
    }

    /** Called for every new list, however it was made. */
    public function applyTo(TodoList $list): void
    {
        $userIds = $this->userIds();
        if ($userIds === [] || User::query()->select(['id', 'role'])->find($list->owner_id)?->isOwner() !== true) {
            return;
        }
        /** @var list<string> $existing an account may have been removed since */
        $existing = User::query()->whereIn('id', $userIds)->pluck('id')->all();
        $this->share([$list->id], $existing);
    }

    /**
     * @param  list<string>  $listIds
     * @param  list<string>  $userIds
     */
    private function share(array $listIds, array $userIds): void
    {
        $rows = [];
        foreach ($listIds as $listId) {
            foreach ($userIds as $userId) {
                $rows[] = ['list_id' => $listId, 'user_id' => $userId, 'created_at' => now()];
            }
        }
        DB::table('list_members')->insertOrIgnore($rows);
    }
}
