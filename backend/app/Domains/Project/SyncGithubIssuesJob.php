<?php

namespace App\Domains\Project;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * "Nu synchroniseren": runs in the queue worker, which has egress (the app container does not).
 * Unique per project until it starts, so repeated clicks queue one sync, while a sync queued during a running one
 * (for example after a repository change) still runs.
 */
final class SyncGithubIssuesJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 120;

    public function __construct(public readonly string $projectId) {}

    public function uniqueId(): string
    {
        return $this->projectId;
    }

    public function handle(GithubIssueSync $sync): void
    {
        $project = Project::query()->select(Project::COLUMNS)->find($this->projectId);
        if ($project !== null) {
            $sync->sync($project);
        }
    }
}
