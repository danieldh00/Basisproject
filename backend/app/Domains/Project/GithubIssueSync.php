<?php

namespace App\Domains\Project;

use App\Domains\Github\GithubIssue;
use App\Domains\Github\GithubIssueClient;
use App\Domains\Github\GithubSyncError;
use App\Domains\Github\GithubSyncFailed;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pulls a project's GitHub issues into its tasks (ADR 0017), through the Github domain's client. GitHub is the source for these tasks:
 * open issue = open task, closed issue (also via a PR with "closes #n") = done, reopened = open again,
 * title follows. An issue of an outsider waits for the owner (firstStage()). Tasks made in the app are never touched. Nothing is written to GitHub.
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
            $batch = $this->client->issues($repo, $since);
            $applied = $this->apply($project->id, $repo, $batch->issues);
            if ($applied === null) {
                // The owner linked another repository while we were fetching; its own sync is queued.
                return null;
            }
        } catch (QueryException $e) {
            // E.g. a constraint the issues did not meet: report like any other failed run, never as a failed job.
            Log::warning('GitHub issue sync failed', ['project' => $project->code, 'repo' => $repo, 'reason' => $e->getMessage()]);
            $this->record($project->id, $repo, null, GithubSyncError::InvalidResponse);

            return GithubSyncError::InvalidResponse;
        } catch (GithubSyncFailed $e) {
            // No token is a setting, not a failure: shown in the panel, not logged every five minutes.
            if ($e->reason !== GithubSyncError::NoToken) {
                Log::warning('GitHub issue sync failed', ['project' => $project->code, 'repo' => $repo, 'reason' => $e->getMessage()]);
            }
            $this->record($project->id, $repo, null, $e->reason);

            return $e->reason;
        }

        if ($applied === false) {
            // Task limit: existing issue tasks were updated, new issues skipped. Keep the window, so they come in
            // once there is room again.
            $this->record($project->id, $repo, null, GithubSyncError::TaskLimit);

            return GithubSyncError::TaskLimit;
        }

        // A capped fetch resumes at the last change it read; the overlap re-reads a few, which is harmless.
        $this->record($project->id, $repo, $batch->complete ? $startedAt : ($batch->resumeFrom ?? $startedAt), null);

        return null;
    }

    /**
     * Writes the issues as tasks, only while the project still links $repo. The project row is locked first;
     * UpdateProjectController takes the same lock when it changes the repository, so the two never interleave.
     *
     * @param  list<GithubIssue>  $issues
     * @return bool|null true: all applied; false: new issues skipped at the task limit (existing ones updated);
     *                   null: the repository changed meanwhile (nothing written)
     *
     * @throws QueryException
     */
    private function apply(string $projectId, string $repo, array $issues): ?bool
    {
        return DB::transaction(function () use ($projectId, $repo, $issues): ?bool {
            $current = DB::table('projects')->where('id', $projectId)->lockForUpdate()->value('github_repo');
            if ($current !== $repo) {
                return null;
            }
            $complete = true;
            $existing = Task::query()
                ->select(['id', 'project_id', 'title', 'stage', 'status', 'done_at', 'archived_at', 'github_issue_number'])
                ->where('project_id', $projectId)
                ->whereNotNull('github_issue_number')
                ->lockForUpdate()
                ->get()
                ->keyBy('github_issue_number');
            $count = Task::countOnBoard($projectId);
            $position = Task::nextPosition($projectId);

            foreach ($issues as $issue) {
                $task = $existing->get($issue->number);
                if ($task === null) {
                    if ($count >= Task::MAX_PER_PROJECT) {
                        $complete = false;

                        continue;
                    }
                    $task = new Task;
                    $task->project_id = $projectId;
                    $task->github_issue_number = $issue->number;
                    $task->stage = self::firstStage($issue);
                    $task->position = $position++;
                    $count++;
                }
                if ($issue->fromOutsider && $task->exists && $task->title !== $issue->title && $task->stage === TaskStatus::Todo->value) {
                    // The author can change the title after the owner approved it: ask again.
                    $task->stage = TaskStatus::Waiting->value;
                }
                $task->title = $issue->title;
                // Keep the first closing time; GitHub reports the latest close. Opening or closing resets the
                // board status (ADR 0031), like ticking a task off in the app does; an open issue keeps "bezig".
                $wasDone = $task->done_at !== null;
                $task->done_at = $issue->closedAt === null ? null : ($task->done_at ?? $issue->closedAt);
                if ($wasDone !== ($task->done_at !== null)) {
                    $task->stage = $task->done_at === null ? self::firstStage($issue) : TaskStatus::Todo->value;
                }
                if ($task->done_at === null) {
                    // A reopened issue comes back from the archive (ADR 0039).
                    $task->archived_at = null;
                }
                TaskStatus::syncReportStatus($task);
                if (! $task->exists || $task->isDirty()) {
                    $task->save();
                }
            }

            return $complete;
        });
    }

    /**
     * A task on "te doen" is approved work for a builder. An issue of somebody who does not work on the repository
     * therefore starts on "wacht"; the owner moves it to "te doen" when it may be built.
     */
    private static function firstStage(GithubIssue $issue): string
    {
        return ($issue->fromOutsider ? TaskStatus::Waiting : TaskStatus::Todo)->value;
    }

    /**
     * Stores the outcome, unless the repository changed meanwhile (then the result belongs to the old one).
     */
    private function record(string $projectId, string $repo, ?CarbonImmutable $syncedAt, ?GithubSyncError $error): void
    {
        // Every run sets attempted_at, also a failed one, so "Nu synchroniseren" can see that it finished.
        $values = ['github_sync_error' => $error?->value, 'github_sync_attempted_at' => CarbonImmutable::now()];
        if ($syncedAt !== null) {
            $values['github_synced_at'] = $syncedAt;
        }
        // Query builder: a sync is not an edit by the owner, so updated_at (list order) stays.
        DB::table('projects')->where('id', $projectId)->where('github_repo', $repo)->update($values);
    }
}
