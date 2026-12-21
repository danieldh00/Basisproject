<?php

namespace App\Domains\Monitor;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One application the status monitor checks every 15 minutes (ADR 0071): a secured health API (`health`) or a plain
 * URL that must answer with the expected status code (`http`). A project can have several.
 *
 * @property string $id
 * @property string $name
 * @property string $kind health or http
 * @property string $url
 * @property string|null $project_id
 * @property bool $enabled
 * @property int $expected_status
 * @property string $min_level
 * @property list<string> $notify_emails
 * @property string $state unknown, up, degraded or down
 * @property int $failures consecutive failed runs
 * @property CarbonImmutable|null $state_since
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable|null $last_ok_at
 * @property int|null $last_status
 * @property int|null $last_latency_ms
 * @property string|null $last_error
 * @property string|null $app_version
 * @property list<array{name: string, status: string, detail: string|null}>|null $details
 * @property string|null $log_cursor
 * @property string|null $logs_error
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Monitor extends Model
{
    use HasUuids;

    public const array COLUMNS = ['id', 'name', 'kind', 'url', 'project_id', 'enabled', 'expected_status', 'min_level', 'notify_emails', 'state', 'failures', 'state_since', 'last_checked_at', 'last_ok_at', 'last_status', 'last_latency_ms', 'last_error', 'app_version', 'details', 'log_cursor', 'logs_error', 'created_at', 'updated_at'];

    public const int MAX = 100;

    public const int MAX_EMAILS = 5;

    /** Lowest to highest; a health API's log entry becomes a ticket from the monitor's min_level up. */
    public const array LEVELS = ['error', 'critical', 'alert', 'emergency'];

    /** @var list<string> */
    protected $fillable = ['name', 'kind', 'url', 'project_id', 'enabled', 'expected_status', 'min_level', 'notify_emails'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'notify_emails' => 'array',
            'details' => 'array',
            'state_since' => 'immutable_datetime',
            'last_checked_at' => 'immutable_datetime',
            'last_ok_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public static function findForApi(string $id): self
    {
        return self::query()->select(self::COLUMNS)->findOrFail($id);
    }
}
