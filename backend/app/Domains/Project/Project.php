<?php

namespace App\Domains\Project;

use App\Domains\Github\GithubSyncError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Something the owner actively works on (P1, ADR 0014).
 *
 * @property string $id
 * @property int $number
 * @property string $name
 * @property string|null $description
 * @property ProjectStatus $status
 * @property ProjectPriority $priority
 * @property int $progress
 * @property bool $status_auto status follows the activity (ProjectAutoStatus); off once set by hand
 * @property bool $claude_may_approve Claude may approve a tested request through MCP (ADR 0094); only SetClaudeApprovalController changes it
 * @property string|null $github_repo owner/name (ADR 0017)
 * @property CarbonImmutable|null $github_synced_at last successful sync (the next one asks for changes since then)
 * @property CarbonImmutable|null $github_sync_attempted_at last run, also a failed one
 * @property GithubSyncError|null $github_sync_error
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read string $code
 * @property-read int $tasks_count only after withTaskCounts()
 * @property-read int $tasks_done_count only after withTaskCounts()
 * @property-read int $tasks_doing_count only after withTaskCounts(): open tasks with status "bezig" (ADR 0031)
 */
final class Project extends Model
{
    use HasUuids;

    /** Every column the API returns; queries select exactly these (no SELECT *). */
    public const array COLUMNS = ['id', 'number', 'name', 'description', 'status', 'priority', 'progress', 'status_auto', 'claude_may_approve', 'github_repo', 'github_synced_at', 'github_sync_attempted_at', 'github_sync_error', 'archived_at', 'created_at', 'updated_at'];

    /** owner/name as GitHub allows it (also a CHECK constraint in migration 0010). */
    public const string GITHUB_REPO_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9-]{0,38}\/[A-Za-z0-9._-]{1,100}$/';

    /** @var list<string> */
    protected $fillable = ['name', 'description', 'status', 'status_auto', 'priority', 'progress', 'github_repo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => ProjectStatus::class,
            'priority' => ProjectPriority::class,
            'progress' => 'integer',
            'status_auto' => 'boolean',
            'claude_may_approve' => 'boolean',
            'github_synced_at' => 'immutable_datetime',
            'github_sync_attempted_at' => 'immutable_datetime',
            'github_sync_error' => GithubSyncError::class,
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * The API columns plus task counts, in one query (two subselects, no N+1).
     *
     * @return Builder<self>
     */
    public static function queryForApi(): Builder
    {
        return self::query()->select(self::COLUMNS)->withCount([
            'tasks',
            'tasks as tasks_done_count' => fn (Builder $q) => $q->whereNotNull('done_at'),
            'tasks as tasks_doing_count' => fn (Builder $q) => $q->whereNull('done_at')->where('stage', TaskStatus::Doing->value),
        ]);
    }

    /**
     * Progress in percent: done/total once the project has tasks (ADR 0016), else the value set by hand.
     */
    public function effectiveProgress(): int
    {
        $total = (int) $this->tasks_count;

        return $total > 0 ? (int) round(100 * (int) $this->tasks_done_count / $total) : $this->progress;
    }

    public function getCodeAttribute(): string
    {
        return sprintf('PRJ-%04d', $this->number);
    }

    /** The id of an existing project (archived included), or ModelNotFoundException (404). For nested resources. */
    public static function findKeyForApi(string $id): string
    {
        return self::query()->select('id')->findOrFail($id)->id;
    }

    /**
     * Only the projects a member may see (ADR 0026); the owner ($memberId null) sees all.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function visibleTo(Builder $query, ?string $memberId): Builder
    {
        if ($memberId === null) {
            return $query;
        }

        return $query->whereExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')->from('project_members')
            ->whereColumn('project_members.project_id', 'projects.id')
            ->where('project_members.user_id', $memberId));
    }

    /**
     * Board order, the one source for every project list: high priority first, then most recently changed.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function inBoardOrder(Builder $query): Builder
    {
        [$prioritySql, $priorityBindings] = ProjectPriority::orderBySql();

        return $query->orderByRaw($prioritySql, $priorityBindings)->orderByDesc('updated_at')->orderBy('number');
    }

    /** Loads one project with the API columns and task counts, or throws ModelNotFoundException (404). */
    public static function findForApi(string $id): self
    {
        return self::queryForApi()->findOrFail($id);
    }
}
