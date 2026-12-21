<?php

namespace App\Domains\Lists;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who sees which list (ADR 0073). The owner sees every list; everyone else sees the lists they own and the lists that
 * were shared with them. Only the owner of a list (or the dashboard owner) shares it or deletes it.
 */
final class ListAccess
{
    /** @return Builder<TodoList> */
    public function lists(User $user): Builder
    {
        $query = TodoList::query()->select(TodoList::COLUMNS);
        if ($user->isOwner()) {
            return $query;
        }

        return $query->where(static fn (Builder $where) => $where
            ->where('owner_id', $user->id)
            ->orWhereIn('id', DB::table('list_members')->select('list_id')->where('user_id', $user->id)));
    }

    public function find(User $user, string $id): ?TodoList
    {
        return $this->lists($user)->whereKey($id)->first();
    }

    public function canManage(User $user, TodoList $list): bool
    {
        return $user->isOwner() || $list->owner_id === $user->id;
    }

    /**
     * Everyone who should hear about a change on the list: its owner and the people it is shared with.
     *
     * @return list<string>
     */
    public function peopleOf(string $listId, string $ownerId): array
    {
        /** @var list<string> $members */
        $members = DB::table('list_members')->where('list_id', $listId)->pluck('user_id')->all();

        return array_values(array_unique([$ownerId, ...$members]));
    }
}
