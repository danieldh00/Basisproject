<?php

namespace App\Domains\RepoContext;

use App\Domains\Github\GithubSyncError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What the linked repository contains (ADR 0052), written by the queue (RepoSnapshotFetch), read by the MCP tools.
 *
 * @property string $id
 * @property string $project_id
 * @property string $github_repo
 * @property string|null $default_branch
 * @property string|null $tree_sha
 * @property string|null $commit_sha
 * @property bool $truncated
 * @property int|null $feature_count feature files stored (docs/features)
 * @property string|null $truncated_reason tree|paths|features|size
 * @property string|null $paths
 * @property list<array{path: string, files: int}>|null $modules
 * @property list<array{path: string, text: string}>|null $docs
 * @property list<array{path: string, number: int, title: string}>|null $adrs
 * @property GithubSyncError|null $error
 * @property CarbonImmutable|null $fetched_at last successful read
 * @property CarbonImmutable|null $attempted_at last run, also a failed one
 */
final class ProjectRepoSnapshot extends Model
{
    use HasUuids;

    protected $table = 'project_repo_snapshots';

    /** Everything the tools return; queries select exactly these. */
    public const array COLUMNS = ['id', 'project_id', 'github_repo', 'default_branch', 'tree_sha', 'commit_sha', 'truncated', 'feature_count', 'truncated_reason', 'paths', 'modules', 'docs', 'adrs', 'error', 'fetched_at', 'attempted_at'];

    /** @var list<string> */
    protected $fillable = ['project_id', 'github_repo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'truncated' => 'boolean',
            'feature_count' => 'integer',
            'modules' => 'array',
            'docs' => 'array',
            'adrs' => 'array',
            'error' => GithubSyncError::class,
            'fetched_at' => 'immutable_datetime',
            'attempted_at' => 'immutable_datetime',
        ];
    }
}
