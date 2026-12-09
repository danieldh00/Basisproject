<?php

namespace App\Domains\Project;

use App\Domains\Github\GithubActivityClient;
use App\Domains\Github\GithubSyncError;
use App\Domains\Github\GithubSyncFailed;
use App\Domains\Github\GithubVersionFile;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Fetches the GitHub activity of one project and stores it (ADR 0022). Each part (commits, pull requests, CI,
 * release) is read on its own: a part GitHub refuses for lack of a permission is marked unavailable and the rest
 * still shows; without a GitHub release the version comes from a manifest file (GithubVersionFile). A repository that is gone, or GitHub being unreachable or rate limited, fails the whole run: the error
 * is stored and the previous data stays. Never throws for GitHub problems.
 */
final class GithubActivityFetch
{
    public function __construct(private readonly GithubActivityClient $client, private readonly GithubVersionFile $versionFile) {}

    public function fetch(Project $project): ?GithubSyncError
    {
        $repo = $project->github_repo;
        if ($repo === null) {
            return null;
        }
        $activity = ProjectGithubActivity::query()->select(ProjectGithubActivity::COLUMNS)->firstOrNew(['project_id' => $project->id]);
        if ($activity->exists && $activity->github_repo !== $repo) {
            // Another repository: the old data says nothing about the new one.
            $activity->forceFill(array_fill_keys(array_diff(ProjectGithubActivity::COLUMNS, ['id', 'project_id', 'unavailable']), null));
            $activity->unavailable = [];
        }
        $activity->github_repo = $repo;
        $activity->attempted_at = CarbonImmutable::now();

        try {
            $activity->forceFill($this->read($repo));
            $activity->error = null;
            $activity->fetched_at = $activity->attempted_at;
        } catch (GithubSyncFailed $e) {
            if ($e->reason !== GithubSyncError::NoToken) {
                Log::warning('GitHub activity fetch failed', ['project' => $project->code, 'repo' => $repo, 'reason' => $e->getMessage()]);
            }
            $activity->error = $e->reason;
        }
        $this->save($activity, $project->id, $repo);

        return $activity->error;
    }

    /**
     * Reads every part first; the caller applies the result only when the whole run succeeded, so a failure halfway
     * never stores half a run.
     *
     * @return array<string, mixed>
     *
     * @throws GithubSyncFailed
     */
    private function read(string $repo): array
    {
        $token = $this->client->token();
        $branch = $this->client->defaultBranch($token, $repo);
        $unavailable = [];

        $commits = $this->part('commits', $unavailable, fn () => $this->client->commits($token, $repo, $branch));
        $pulls = $this->part('pulls', $unavailable, fn () => $this->client->openPulls($token, $repo));
        $ci = $this->part('ci', $unavailable, fn () => $this->client->ciState($token, $repo, $branch));
        $release = $this->part('release', $unavailable, fn () => $this->client->latestRelease($token, $repo) ?? $this->declaredVersion($token, $repo, $branch));
        // A refused compare only hides the "+ N"; the release itself is known, so it is not marked unavailable.
        $ignored = [];
        $base = $release === null ? null : (array_key_exists('base', $release) ? $release['base'] : $release['tag']);
        $ahead = $base === null ? null
            : $this->part('compare', $ignored, fn () => $this->client->commitsAhead($token, $repo, $base, $branch));

        return [
            'default_branch' => $branch,
            'commits' => $commits,
            'open_pulls' => $pulls['count'] ?? null,
            'pulls' => $pulls['items'] ?? null,
            'ci_state' => $ci['state'] ?? null,
            'ci_url' => $ci['url'] ?? null,
            'ci_at' => isset($ci['at']) ? CarbonImmutable::parse($ci['at']) : null,
            'release_tag' => $release['tag'] ?? null,
            'release_url' => $release['url'] ?? null,
            'release_at' => isset($release['at']) ? CarbonImmutable::parse($release['at']) : null,
            'commits_since_release' => $ahead,
            'unavailable' => array_values(array_unique($unavailable)),
        ];
    }

    /**
     * The version a manifest file declares (no GitHub release), in the release shape: the tag is the version, the
     * link points at the file, the time and the base for "commits after" are the commit that last changed it.
     *
     * @return array{tag: string, url: string, at: string|null, base: string|null}|null
     *
     * @throws GithubSyncFailed
     */
    private function declaredVersion(string $token, string $repo, string $branch): ?array
    {
        try {
            $found = $this->versionFile->find($token, $repo, $branch);
        } catch (GithubSyncFailed $e) {
            // Only a fallback: a failing manifest read gives "no version", not a failed run. A rate limit still stops
            // the run (the next request would fail as well), and a refused permission marks the part as unavailable.
            if ($e->reason === GithubSyncError::RateLimited || ($e->reason === GithubSyncError::Unauthorized && $e->status === 403)) {
                throw $e;
            }
            Log::info('GitHub version file not readable', ['repo' => $repo, 'reason' => $e->getMessage()]);

            return null;
        }

        return $found === null ? null : ['tag' => $found['version'], 'url' => $found['url'], 'at' => $found['at'], 'base' => $found['sha']];
    }

    /**
     * Runs one part; a refused permission (403) marks it unavailable and gives null. A 401 (token no longer valid) is
     * not a missing permission and fails the run.
     *
     * @template T
     *
     * @param  list<string>  $unavailable
     * @param  callable(): T  $read
     * @return T|null
     *
     * @throws GithubSyncFailed for every other failure
     */
    private function part(string $name, array &$unavailable, callable $read): mixed
    {
        try {
            return $read();
        } catch (GithubSyncFailed $e) {
            if ($e->reason !== GithubSyncError::Unauthorized || $e->status !== 403) {
                throw $e;
            }
            $unavailable[] = $name;

            return null;
        }
    }

    /**
     * Saves the row, unless the project meanwhile links another repository (then its own fetch is queued). The project
     * row stays locked until the save, so a repository change cannot slip in between check and write. When a parallel
     * fetch inserted the first row in the meantime, its fresh data stands and this run writes nothing.
     */
    private function save(ProjectGithubActivity $activity, string $projectId, string $repo): void
    {
        DB::transaction(function () use ($activity, $projectId, $repo): void {
            $current = Project::query()->whereKey($projectId)->lockForUpdate()->value('github_repo');
            if ($current !== $repo) {
                return;
            }
            if ($activity->exists) {
                $activity->save();

                return;
            }
            try {
                // Own savepoint, so a failed insert leaves the surrounding transaction usable.
                DB::transaction(fn () => $activity->save());
            } catch (UniqueConstraintViolationException) {
                // A parallel fetch of the same repository was first.
            }
        });
    }
}
