<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A task of a project (P1b, ADR 0016; board and status ADR 0031). Open tasks have done_at null.
 *
 * @property string $id
 * @property string $project_id
 * @property string|null $section_id
 * @property string $title
 * @property string|null $description
 * @property string $stage todo, doing or waiting; only meaningful while done_at is null (TaskStatus)
 * @property CarbonImmutable|null $done_at
 * @property CarbonImmutable|null $archived_at off the board (ADR 0039); only set while done_at is set
 * @property int $position
 * @property int|null $github_issue_number
 * @property string $report_id the id again, as a generated column: every task is a report (ADR 0055, 0057)
 * @property int $number the TAK number of the task
 * @property string|null $reporter_id who filed it; null for the owner's own and GitHub tasks
 * @property string|null $status the report status (accepted, question, building, pr_open, done, rejected) that stage and done_at follow; null only on a model that is not saved yet
 * @property int|null $pr_number the pull request that builds this task (ADR 0037)
 * @property string|null $pr_url
 * @property string|null $approved_by cleared here when the status moves away from testing/done (ADR 0074)
 * @property CarbonImmutable|null $approved_at
 * @property string|null $approved_via
 * @property string|null $approval_comment_id
 * @property int $comment_count kept with every new comment (TaskComments)
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Task extends Model
{
    use HasUuids;

    protected $table = 'project_tasks';

    /** Every column the API returns; queries select exactly these (no SELECT *). */
    public const array COLUMNS = ['id', 'project_id', 'section_id', 'title', 'description', 'stage', 'done_at', 'position', 'github_issue_number', 'report_id', 'number', 'reporter_id', 'status', 'pr_number', 'pr_url', 'comment_count', 'archived_at', 'created_at', 'updated_at'];

    /** One owner; a hard cap on the tasks on the board (archive not counted) keeps lists and the prompt bounded. */
    public const int MAX_PER_PROJECT = 500;

    /** A done task leaves the board this long after it was done (ADR 0039). */
    public const int ARCHIVE_AFTER_HOURS = 24;

    /** The archive view shows the most recently done tasks; older ones stay in the database. */
    public const int ARCHIVE_LIST_LIMIT = 200;

    /** @var list<string> */
    protected $fillable = ['title', 'position'];

    /** A new task has no comments yet and is accepted; the database defaults are not read back after an insert. */
    protected $attributes = ['comment_count' => 0, 'status' => 'accepted'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'done_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'position' => 'integer',
            'github_issue_number' => 'integer',
            'pr_number' => 'integer',
            'comment_count' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * The tasks of one project in list order.
     *
     * @param  list<string>  $columns  only the columns the caller needs (default: the API columns)
     * @return Builder<self>
     */
    public static function forProject(string $projectId, array $columns = self::COLUMNS): Builder
    {
        return self::query()->select($columns)->where('project_id', $projectId)->orderBy('position')->orderBy('created_at');
    }

    /**
     * The tasks on the board of one project (not archived) in list order.
     *
     * @return Builder<self>
     */
    public static function onBoard(string $projectId): Builder
    {
        return self::forProject($projectId)->whereNull('archived_at');
    }

    /** Number of tasks on the board of a project, for the cap; the archive does not count. */
    public static function countOnBoard(string $projectId): int
    {
        return self::query()->where('project_id', $projectId)->whereNull('archived_at')->count();
    }

    /** Position for a new task: after the last one. */
    public static function nextPosition(string $projectId): int
    {
        $max = self::query()->where('project_id', $projectId)->max('position');

        return is_numeric($max) ? (int) $max + 1 : 0;
    }

    /** Loads one task of the given project, or throws ModelNotFoundException (404). */
    public static function findForApi(string $projectId, string $id): self
    {
        return self::query()->select(self::COLUMNS)->where('project_id', $projectId)->findOrFail($id);
    }

    /** The same, with the row locked until the end of the transaction: two changes at once follow each other. */
    public static function lockForApi(string $projectId, string $id): self
    {
        return self::query()->select(self::COLUMNS)->where('project_id', $projectId)->lockForUpdate()->findOrFail($id);
    }
}
