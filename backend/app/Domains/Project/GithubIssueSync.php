<?php

namespace App\Domains\Project;

use App\Domains\Github\GithubIssue;
use App\Domains\Github\GithubIssueClient;
use App\Domains\Github\GithubSyncError;
use App\Domains\Github\GithubSyncFailed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pulls a project's GitHub issues into its tasks (ADR 0017), through the Github domain's client. GitHub is the source for these tasks:
 * open issue = open task, closed issue (also via a PR with "closes #n") = done, reopened = open again,
 * title follows. Tasks made in the app are never touched. Nothing is written to GitHub.
 */
final class GithubIssueSync
{
    /** Overlap with the previous run, so an issue changed during that run is not missed. */
    private const int OVERLAP_MINUTES = 5;

    public function __construct(private readonly GithubIssueClient $client) {}

    /**
     * Syncs one project. Never throws for GitHub problems: the error code lands on the project and in the log
     * (one warning per failed run, no alarm flood).
     */
    public function sync(Project $project): ?GithubSyncError
    {
        $repo = $project->github_repo;
        if ($repo === null) {
            return null;
        }
        $startedAt = CarbonImmutable::now();
        $since = $project->github_synced_at?->subMinutes(self::OVERLAP_MINUTES);

        try {
            $issues = $this->client->issues($repo, $since);
            $this->apply($project->id, $issues);
        } catch (GithubSyncFailed $e) {
            // No token is a setting, not a failure: shown in the panel, not logged every five minutes.
            if ($e->reason !== GithubSyncError::NoToken) {
                Log::warning('GitHub issue sync failed', ['project' => $project->code, 'repo' => $repo, 'reason' => $e->getMessage()]);
            }
            $this->record($project->id, $repo, null, $e->reason);

            return $e->reason;
        }

        $this->record($project->id, $repo, $startedAt, null);

        return null;
    }

    /**
     * @param  list<GithubIssue>  $issues
     *
     * @throws GithubSyncFailed when the project would pass the task limit
     */
    private function apply(string $projectId, array $issues): void
    {
        DB::transaction(function () use ($projectId, $issues): void {
            $existing = Task::query()
                ->select(['id', 'project_id', 'title', 'done_at', 'github_issue_number'])
                ->where('project_id', $projectId)
                ->whereNotNull('github_issue_number')
                ->lockForUpdate()
                ->get()
                ->keyBy('github_issue_number');
            $count = Task::query()->where('project_id', $projectId)->count();
            $position = Task::nextPosition($projectId);

            foreach ($issues as $issue) {
                $task = $existing->get($issue->number);
                if ($task === null) {
                    if ($count >= Task::MAX_PER_PROJECT) {
                        throw new GithubSyncFailed(GithubSyncError::TaskLimit);
                    }
                    $task = new Task;
                    $task->project_id = $projectId;
                    $task->github_issue_number = $issue->number;
                    $task->position = $position++;
                    $count++;
                }
                $task->title = $issue->title;
                // Keep the first closing time; GitHub reports the latest close.
                $task->done_at = $issue->closedAt === null ? null : ($task->done_at ?? $issue->closedAt);
                if (! $task->exists || $task->isDirty()) {
                    $task->save();
                }
            }
        });
    }

    /**
     * Stores the outcome, unless the repository changed meanwhile (then the result belongs to the old one).
     */
    private function record(string $projectId, string $repo, ?CarbonImmutable $syncedAt, ?GithubSyncError $error): void
    {
        $values = ['github_sync_error' => $error?->value];
        if ($syncedAt !== null) {
            $values['github_synced_at'] = $syncedAt;
        }
        // Query builder: a sync is not an edit by the owner, so updated_at (list order) stays.
        DB::table('projects')->where('id', $projectId)->where('github_repo', $repo)->update($values);
    }
}
