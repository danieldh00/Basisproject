<?php

namespace App\Domains\ExternalSource\Sync;

use App\Domains\ExternalSource\Client\RemoteItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes remote items into external_records. Idempotent and order-safe: a row only changes when the incoming version
 * is at least the stored one, so a late or repeated page never rolls a record back. A tombstone keeps the last data.
 */
final class RecordMirror
{
    /**
     * @param  list<RemoteItem>  $items
     */
    public function upsert(string $sourceId, string $collectionId, array $items): void
    {
        if ($items === []) {
            return;
        }
        // The last occurrence of an id in one batch wins; PostgreSQL refuses two rows for one key in a single upsert.
        $byId = [];
        foreach ($items as $item) {
            $byId[$item->id] = $item;
        }

        $now = now()->utc()->toIso8601ZuluString();
        $rows = [];
        $bindings = [];
        foreach ($byId as $item) {
            $rows[] = '(?::uuid, ?::uuid, ?::uuid, ?, ?::bigint, ?::boolean, ?::jsonb, ?::timestamptz, ?::timestamptz, ?::timestamptz)';
            array_push($bindings, (string) Str::uuid7(), $sourceId, $collectionId, $item->id, $item->version, $item->deleted ? 'true' : 'false',
                json_encode((object) ($item->deleted ? [] : $item->data), JSON_THROW_ON_ERROR), $now, $now, $now);
        }

        DB::statement(
            'INSERT INTO external_records (id, source_id, collection_id, remote_id, remote_version, deleted, data, synced_at, created_at, updated_at) VALUES '
            .implode(', ', $rows)
            .' ON CONFLICT (source_id, collection_id, remote_id) DO UPDATE SET
                remote_version = excluded.remote_version,
                deleted = excluded.deleted,
                data = CASE WHEN excluded.deleted THEN external_records.data ELSE excluded.data END,
                synced_at = excluded.synced_at,
                updated_at = excluded.updated_at
              WHERE external_records.remote_version <= excluded.remote_version',
            $bindings,
        );
    }
}
