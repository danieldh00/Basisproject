<?php

namespace App\Domains\Project;

use App\Domains\Github\GithubSyncError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The GitHub activity of one project (ADR 0022), written by the queue (GithubActivityFetch), read by the API.
 *
 * @property string $id
 * @property string $project_id
 * @property string $github_repo
 * @property string|null $default_branch
 * @property string|null $ci_state success|failure|pending|none
 * @property string|null $ci_url
 * @property CarbonImmutable|null $ci_at
 * @property int|null $open_pulls null = unknown (no permission yet)
 * @property list<array{number: int, title: string, draft: bool, author: string|null, at: string, url: string}>|null $pulls
 * @property list<array{sha: string, message: string, author: string|null, at: string, url: string}>|null $commits
 * @property string|null $release_tag
 * @property string|null $release_url
 * @property CarbonImmutable|null $release_at
 * @property int|null $commits_since_release
 * @property list<string> $unavailable parts GitHub refused for lack of a permission
 * @property GithubSyncError|null $error
 * @property CarbonImmutable|null $fetched_at last successful fetch
 * @property CarbonImmutable|null $attempted_at last run, also a failed one
 */
final class ProjectGithubActivity extends Model
{
    use HasUuids;

    protected $table = 'project_github_activity';

    /** Everything the API returns; queries select exactly these. */
    public const array COLUMNS = ['id', 'project_id', 'github_repo', 'default_branch', 'ci_state', 'ci_url', 'ci_at', 'open_pulls', 'pulls', 'commits', 'release_tag', 'release_url', 'release_at', 'commits_since_release', 'unavailable', 'error', 'fetched_at', 'attempted_at'];

    /** The short form for the board: no lists. */
    public const array SUMMARY_COLUMNS = ['id', 'project_id', 'github_repo', 'ci_state', 'open_pulls', 'release_tag', 'commits_since_release', 'unavailable', 'error', 'fetched_at'];

    /** The parts of the activity, as listed in `unavailable`. */
    public const array PARTS = ['commits', 'pulls', 'ci', 'release'];

    /** @var list<string> */
    protected $fillable = ['project_id', 'github_repo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ci_at' => 'immutable_datetime',
            'open_pulls' => 'integer',
            'pulls' => 'array',
            'commits' => 'array',
            'release_at' => 'immutable_datetime',
            'commits_since_release' => 'integer',
            'unavailable' => 'array',
            'error' => GithubSyncError::class,
            'fetched_at' => 'immutable_datetime',
            'attempted_at' => 'immutable_datetime',
        ];
    }
}
