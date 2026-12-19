<?php

namespace App\Domains\Report;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A report (melding, ADR 0028): a bug or wish for one project. Code TAK-0001 from `number`. Since ADR 0055 a report is a
 * row of `project_tasks` (the board card IS the report); this model sees only the rows that have a status, so an ordinary
 * task never shows up as a report.
 *
 * @property string $id
 * @property int $number
 * @property string $project_id
 * @property string|null $reporter_id
 * @property string $type
 * @property string $priority
 * @property string $title
 * @property string $body
 * @property string|null $page
 * @property string|null $device
 * @property ReportStatus $status
 * @property int|null $pr_number
 * @property string|null $pr_url
 * @property string|null $version
 * @property string|null $rejection_reason
 * @property string $stage board column of an open report (ADR 0031), kept by ReportTasks
 * @property CarbonImmutable|null $done_at
 * @property CarbonImmutable|null $archived_at
 * @property int $position
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read string $code
 */
final class Report extends Model
{
    use HasUuids;

    protected $table = 'project_tasks';

    /** Every column the services return; queries select exactly these (no SELECT *). */
    public const array COLUMNS = ['id', 'number', 'project_id', 'reporter_id', 'type', 'priority', 'title', 'body', 'page', 'device', 'status', 'pr_number', 'pr_url', 'version', 'rejection_reason', 'stage', 'done_at', 'archived_at', 'position', 'created_at', 'updated_at'];

    public const array TYPES = ['bug', 'wish'];

    public const array PRIORITIES = ['low', 'normal', 'high'];

    public const array DEVICES = ['phone', 'pc'];

    /** A cap per project keeps lists and the builder's context bounded. */
    public const int MAX_OPEN_PER_PROJECT = 500;

    /**
     * Defaults so a freshly created model has every column loaded (strict mode forbids missing attributes).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'priority' => 'normal',
        'status' => 'accepted',
        'page' => null,
        'device' => null,
        'pr_number' => null,
        'pr_url' => null,
        'version' => null,
        'rejection_reason' => null,
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('report', static fn (Builder $query) => $query->whereNotNull('project_tasks.status'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => ReportStatus::class,
            'pr_number' => 'integer',
            'position' => 'integer',
            'done_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function getCodeAttribute(): string
    {
        return sprintf('TAK-%04d', $this->number);
    }
}
