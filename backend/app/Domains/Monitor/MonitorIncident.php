<?php

namespace App\Domains\Monitor;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A problem of a monitor (an outage or a recurring urgent log line) and the ticket made for it (ADR 0071). While it is
 * open, a repeat only counts up; a new ticket is made only after the old one is done or deleted.
 *
 * @property string $id
 * @property string $monitor_id
 * @property string $kind down or log
 * @property string $fingerprint
 * @property string $title
 * @property string|null $task_id
 * @property int $occurrences
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $resolved_at
 */
final class MonitorIncident extends Model
{
    use HasUuids;

    public const array COLUMNS = ['id', 'monitor_id', 'kind', 'fingerprint', 'title', 'task_id', 'occurrences', 'first_seen_at', 'last_seen_at', 'resolved_at'];

    /** @var list<string> */
    protected $fillable = ['monitor_id', 'kind', 'fingerprint', 'title', 'task_id', 'occurrences', 'first_seen_at', 'last_seen_at', 'resolved_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
