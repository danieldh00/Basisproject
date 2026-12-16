<?php

namespace App\Domains\RepoContext;

use App\Domains\Project\Project;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Reads a project's repository into its snapshot in the queue worker (the app container has no egress, ADR 0052).
 * Unique per project until it starts, like the activity fetch it follows.
 */
final class RefreshRepoSnapshotJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(public readonly string $projectId) {}

    public function uniqueId(): string
    {
        return $this->projectId;
    }

    public function handle(RepoSnapshotFetch $fetch): void
    {
        $project = Project::query()->select(Project::COLUMNS)->find($this->projectId);
        if ($project !== null && $project->archived_at === null) {
            $fetch->fetch($project);
        }
    }
}
