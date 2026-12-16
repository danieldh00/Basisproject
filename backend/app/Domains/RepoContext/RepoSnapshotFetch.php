<?php

namespace App\Domains\RepoContext;

use App\Domains\Github\GithubActivityClient;
use App\Domains\Github\GithubSyncError;
use App\Domains\Github\GithubSyncFailed;
use App\Domains\Project\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

/**
 * Reads the repository of one project into its snapshot (ADR 0052). One tree request per run; the documentation files
 * are only read when the tree changed. A failure stores the error and keeps the previous data. Never throws for
 * GitHub problems.
 */
final class RepoSnapshotFetch
{
    public function __construct(private readonly GithubActivityClient $github, private readonly RepoSnapshotClient $client) {}

    public function fetch(Project $project): ?GithubSyncError
    {
        $repo = $project->github_repo;
        if ($repo === null) {
            return null;
        }
        $snapshot = ProjectRepoSnapshot::query()->select(ProjectRepoSnapshot::COLUMNS)->firstOrNew(['project_id' => $project->id]);
        if ($snapshot->exists && $snapshot->github_repo !== $repo) {
            // Another repository: the old data says nothing about the new one.
            $snapshot->forceFill(array_fill_keys(array_diff(ProjectRepoSnapshot::COLUMNS, ['id', 'project_id']), null));
            $snapshot->truncated = false;
        }
        $snapshot->github_repo = $repo;
        $snapshot->attempted_at = CarbonImmutable::now();

        try {
            $this->read($snapshot, $repo);
            $snapshot->error = null;
            $snapshot->fetched_at = $snapshot->attempted_at;
        } catch (GithubSyncFailed $e) {
            if ($e->reason !== GithubSyncError::NoToken) {
                Log::warning('Repo snapshot failed', ['project' => $project->code, 'repo' => $repo, 'reason' => $e->getMessage()]);
            }
            $snapshot->error = $e->reason;
        }
        $this->save($snapshot, $project->id, $repo);

        return $snapshot->error;
    }

    /** @throws GithubSyncFailed */
    private function read(ProjectRepoSnapshot $snapshot, string $repo): void
    {
        $token = $this->github->token();
        $branch = $this->github->defaultBranch($token, $repo);
        $tree = $this->client->tree($token, $repo, $branch);
        $snapshot->default_branch = $branch;
        if ($snapshot->tree_sha === $tree['sha'] && $snapshot->docs !== null) {
            return;
        }

        $paths = RepoSnapshotBuilder::keep($tree['paths']);
        $docs = [];
        $bytes = 0;
        // With one file per feature, those say what exists and the general documents are skipped: fewer requests, less noise.
        $featurePaths = RepoSnapshotBuilder::featurePaths($paths);
        foreach ($featurePaths === [] ? RepoSnapshotBuilder::docPaths($paths) : [] as $path) {
            $text = $this->client->file($token, $repo, $branch, $path);
            if ($text === null || ! RepoSnapshotBuilder::safeText($text) || $bytes + strlen($text) > RepoSnapshotBuilder::MAX_DOCS_BYTES) {
                continue;
            }
            $bytes += strlen($text);
            $docs[] = ['path' => $path, 'text' => $text];
        }
        $featureBytes = 0;
        $featureCount = 0;
        $tooLarge = false;
        foreach (array_slice($featurePaths, 0, RepoSnapshotBuilder::MAX_FEATURES) as $path) {
            $text = $this->client->file($token, $repo, $branch, $path);
            if ($text === null || ! RepoSnapshotBuilder::safeText($text)) {
                continue;
            }
            if ($featureBytes + strlen($text) > RepoSnapshotBuilder::MAX_FEATURES_BYTES) {
                $tooLarge = true;

                continue;
            }
            $featureBytes += strlen($text);
            $featureCount++;
            $docs[] = ['path' => $path, 'text' => $text];
        }
        $reason = match (true) {
            $tree['truncated'] => 'tree',
            count($paths) >= RepoSnapshotBuilder::MAX_PATHS => 'paths',
            count($featurePaths) > RepoSnapshotBuilder::MAX_FEATURES => 'features',
            $tooLarge => 'size',
            default => null,
        };

        $snapshot->forceFill([
            'tree_sha' => $tree['sha'],
            'commit_sha' => $this->client->commit($token, $repo, $branch),
            'truncated' => $reason !== null,
            'truncated_reason' => $reason,
            'feature_count' => $featureCount,
            'paths' => implode("\n", $paths),
            'modules' => RepoSnapshotBuilder::modules($paths),
            'docs' => $docs,
            'adrs' => RepoSnapshotBuilder::adrs($paths),
        ]);
    }

    private function save(ProjectRepoSnapshot $snapshot, string $projectId, string $repo): void
    {
        try {
            $snapshot->save();
        } catch (UniqueConstraintViolationException) {
            // Two runs for one project at once: the other one wrote first, this one has nothing to add.
            Log::info('Repo snapshot written concurrently', ['project_id' => $projectId, 'repo' => $repo]);
        }
    }
}
