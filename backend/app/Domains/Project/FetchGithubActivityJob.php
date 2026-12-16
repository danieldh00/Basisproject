<?php

namespace App\Domains\Project;

use App\Domains\RepoContext\RefreshRepoSnapshotJob;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Reads a project's GitHub activity in the queue worker (the app container has no egress, ADR 0022).
 * Unique per project until it starts, like the issue sync.
 */
final class FetchGithubActivityJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(public readonly string $projectId) {}

    public function uniqueId(): string
    {
        return $this->projectId;
    }

    public function handle(GithubActivityFetch $fetch): void
    {
        $project = Project::query()->select(Project::COLUMNS)->find($this->projectId);
        if ($project !== null && $project->archived_at === null) {
            // The repository snapshot (ADR 0052) follows the activity: same token, same ten-minute rhythm.
            if ($fetch->fetch($project) === null && $project->github_repo !== null) {
                RefreshRepoSnapshotJob::dispatch($project->id);
            }
        }
    }
}
