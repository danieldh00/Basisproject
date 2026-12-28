<?php

namespace App\Domains\ExternalSource;

use App\Domains\ExternalSource\Changes\ChangeAction;
use App\Domains\ExternalSource\Changes\ChangeStatus;
use App\Domains\ExternalSource\Client\SourceError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A change the owner made, waiting for (or done by) the queue: create, update or delete at the source.
 *
 * @property string $id
 * @property string $source_id
 * @property string $collection_id
 * @property string|null $remote_id null for a create until the source answered
 * @property ChangeAction $action
 * @property array<string, mixed>|null $payload
 * @property int|null $base_version the version the owner edited (If-Match)
 * @property ChangeStatus $status
 * @property SourceError|null $error
 * @property string|null $message the source's own explanation of a refusal
 * @property string $request_id
 * @property string|null $user_id
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ExternalChange extends Model
{
    use HasUuids;

    public const array COLUMNS = ['id', 'source_id', 'collection_id', 'remote_id', 'action', 'payload', 'base_version', 'status', 'error', 'message', 'request_id', 'user_id', 'processed_at', 'created_at', 'updated_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ChangeAction::class,
            'payload' => FieldValues::class,
            'base_version' => 'integer',
            'status' => ChangeStatus::class,
            'error' => SourceError::class,
            'processed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
