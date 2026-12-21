<?php

namespace App\Domains\Lists;

use Illuminate\Support\Facades\DB;

/** What was added to a list before, for the suggestions while typing (ADR 0073). */
final class ListHistory
{
    public function bump(string $listId, string $summary): void
    {
        $summary = trim($summary);
        $key = mb_strtolower($summary);
        if ($key === '') {
            return;
        }
        DB::table('list_item_history')->upsert(
            [['list_id' => $listId, 'item_key' => mb_substr($key, 0, 200), 'summary' => mb_substr($summary, 0, 200), 'use_count' => 1, 'last_used_at' => now()]],
            ['list_id', 'item_key'],
            ['summary' => DB::raw('excluded.summary'), 'use_count' => DB::raw('list_item_history.use_count + 1'), 'last_used_at' => DB::raw('excluded.last_used_at')],
        );
    }
}
