<?php

namespace App\Domains\ExternalSource;

use App\Domains\ExternalSource\Client\SourceError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Another app whose data the dashboard mirrors and edits through its admin API (ADR 0018). Each source has its own
 * token (set in the app, ADR 0020, or a fallback secrets folder), sync job, status and mirror, so one failing source never affects another.
 *
 * @property string $id
 * @property string $name
 * @property string $base_url
 * @property string|null $secret_ref fallback folder under the queue's secrets directory (ADR 0018); null when the token is set in the app
 * @property bool $enabled
 * @property string|null $contract_version
 * @property string|null $app_name
 * @property string|null $app_version
 * @property CarbonImmutable|null $last_sync_at last successful sync
 * @property CarbonImmutable|null $sync_attempted_at last run, also a failed one
 * @property SourceError|null $sync_error
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ExternalSource extends Model
{
    use HasUuids;

    public const array COLUMNS = ['id', 'name', 'base_url', 'secret_ref', 'enabled', 'contract_version', 'app_name', 'app_version', 'last_sync_at', 'sync_attempted_at', 'sync_error', 'created_at', 'updated_at'];

    /** @var list<string> */
    protected $fillable = ['name', 'base_url', 'secret_ref', 'enabled'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'last_sync_at' => 'immutable_datetime',
            'sync_attempted_at' => 'immutable_datetime',
            'sync_error' => SourceError::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** Loads one source with the API columns, or throws ModelNotFoundException (404). */
    public static function findForApi(string $id): self
    {
        return self::query()->select(self::COLUMNS)->findOrFail($id);
    }
}
