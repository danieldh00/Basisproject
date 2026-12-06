<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\ExternalChange;
use App\Domains\ExternalSource\ExternalRecord;

/**
 * The API shape of a mirrored record, with the open change on it (pending, conflict or failed), if any.
 */
final class RecordResource
{
    /**
     * @return array<string, mixed>
     */
    public static function make(ExternalRecord $record, ?ExternalChange $change): array
    {
        return [
            'remote_id' => $record->remote_id,
            'version' => $record->remote_version,
            'deleted' => $record->deleted,
            'data' => (object) $record->data,
            'synced_at' => $record->synced_at->utc()->toIso8601ZuluString(),
            'change' => $change === null ? null : ChangeResource::make($change),
        ];
    }
}
