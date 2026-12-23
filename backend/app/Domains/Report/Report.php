<?php

namespace App\Domains\Report;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A report (melding, ADR 0028): a bug or wish for one project. Code TAK-0001 from `number`. Since ADR 0055 a report is a
 * row of `project_tasks` (the board card IS the report) and since ADR 0057 every task is one: an ordinary task has no
 * reporter, type or priority. The text of a report (`body`) is the task's `description`.
 *
 * @property string $id
 * @property int $number
 * @property string $project_id
 * @property string|null $reporter_id null for the owner's own and GitHub tasks
 * @property string|null $type
 * @property string|null $priority
 * @property string $title
 * @property string|null $body the task's description
 * @property string|null $page
 * @property string|null $device
 * @property ReportStatus $status
 * @property int|null $pr_number
 * @property int|null $github_issue_number the GitHub issue this task follows (ADR 0017)
 * @property string|null $pr_url
 * @property string|null $version
 * @property string|null $rejection_reason
 * @property string|null $test_url link to the screen to test (ADR 0074)
 * @property string|null $test_instructions what to check
 * @property int $test_round how often it was offered for testing
 * @property string|null $approved_by who approved it: in the dashboard, or the account of the AI connection (ADR 0094)
 * @property CarbonImmutable|null $approved_at
 * @property string|null $approved_via dashboard or mcp; null for approvals from before ADR 0094 (all dashboard)
 * @property string|null $approval_comment_id the comment with the test report of an approval through MCP
 * @property int|null $refused_round last test round a person refused or withdrew the approval of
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
    public const array COLUMNS = ['id', 'number', 'project_id', 'reporter_id', 'type', 'priority', 'title', 'description', 'page', 'device', 'status', 'pr_number', 'pr_url', 'version', 'rejection_reason', 'test_url', 'test_instructions', 'test_round', 'approved_by', 'approved_at', 'approved_via', 'approval_comment_id', 'refused_round', 'stage', 'done_at', 'archived_at', 'position', 'github_issue_number', 'created_at', 'updated_at'];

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
        'github_issue_number' => null,
        'pr_url' => null,
        'version' => null,
        'rejection_reason' => null,
        'test_url' => null,
        'test_instructions' => null,
        'test_round' => 0,
        'approved_by' => null,
        'approved_at' => null,
        'approved_via' => null,
        'approval_comment_id' => null,
        'refused_round' => null,
    ];

    protected static function booted(): void
    {
        // Every row has a status since ADR 0057; the scope stays as a guard for rows written by older code.
        self::addGlobalScope('report', static fn (Builder $query) => $query->whereNotNull('project_tasks.status'));
    }

    /**
     * The report text lives in the task's `description` column (ADR 0057).
     *
     * @return Attribute<string|null, string|null>
     */
    protected function body(): Attribute
    {
        return Attribute::make(
            get: static fn (mixed $value, array $attributes): ?string => is_string($attributes['description'] ?? null) ? $attributes['description'] : null,
            set: static fn (?string $value): array => ['description' => $value],
        );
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
            'github_issue_number' => 'integer',
            'position' => 'integer',
            'test_round' => 'integer',
            'refused_round' => 'integer',
            'approved_at' => 'immutable_datetime',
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
