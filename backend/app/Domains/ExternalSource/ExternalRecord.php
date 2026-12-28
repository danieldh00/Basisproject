<?php

namespace App\Domains\ExternalSource;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The mirror of one remote record. Written by the sync (and by a successful write), read by the SPA.
 *
 * @property string $id
 * @property string $source_id
 * @property string $collection_id
 * @property string $remote_id
 * @property int $remote_version
 * @property bool $deleted
 * @property array<string, mixed> $data
 * @property CarbonImmutable $synced_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ExternalRecord extends Model
{
    use HasUuids;

    public const array COLUMNS = ['id', 'source_id', 'collection_id', 'remote_id', 'remote_version', 'deleted', 'data', 'synced_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'remote_version' => 'integer',
            'deleted' => 'boolean',
            'data' => FieldValues::class,
            'synced_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
