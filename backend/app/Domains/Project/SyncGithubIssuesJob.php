<?php

namespace App\Domains\Project;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * "Nu synchroniseren": runs in the queue worker, which has egress (the app container does not).
 * Unique per project, so repeated clicks queue one sync.
 */
final class SyncGithubIssuesJob implements ShouldBeUnique, ShouldQueue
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
