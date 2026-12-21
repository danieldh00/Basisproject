<?php

namespace App\Domains\Monitor;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of one monitor: the history behind the uptime figures (ADR 0071). Kept 30 days.
 *
 * @property string $id
 * @property string $monitor_id
 * @property CarbonImmutable $checked_at
 * @property bool $ok
 * @property string $state
 * @property int|null $status
 * @property int|null $latency_ms
 * @property string|null $error
 */
final class MonitorCheck extends Model
{
    use HasUuids;

    public $timestamps = false;

    public const array COLUMNS = ['id', 'monitor_id', 'checked_at', 'ok', 'state', 'status', 'latency_ms', 'error'];

    /** @var list<string> */
    protected $fillable = ['monitor_id', 'checked_at', 'ok', 'state', 'status', 'latency_ms', 'error'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ok' => 'boolean', 'checked_at' => 'immutable_datetime'];
    }
}
