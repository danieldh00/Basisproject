<?php

namespace App\Domains\Lists;

use App\Models\User;

/**
 * Read-only list figures for other domains (the start screen). Other domains use this service, never the models, so
 * the module boundary stays explicit. Counts only the lists the user sees (ListAccess).
 */
final class ListOverview
{
    public function __construct(private readonly ListAccess $access) {}

    /** @return array{lists: int, open_items: int} */
    public function counts(User $user): array
    {
        $ids = $this->access->lists($user)->pluck('id');

        return [
            'lists' => $ids->count(),
            'open_items' => ListItem::query()->whereIn('list_id', $ids)->where('status', 'open')->count(),
        ];
    }
}
