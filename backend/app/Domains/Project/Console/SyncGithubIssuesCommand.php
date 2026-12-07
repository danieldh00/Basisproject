<?php

namespace App\Domains\Project\Console;

use App\Domains\Project\ImportGithubReposJob;
use App\Domains\Project\Project;
use App\Domains\Project\SyncGithubIssuesJob;
use Illuminate\Console\Command;

/**
 * Scheduled every 5 minutes (routes/console.php). Queues one sync job per active project with a repository;
 * the queue worker runs them, so only that container needs the token and egress. Archived projects are left alone.
 */
final class SyncGithubIssuesCommand extends Command
{
    protected $signature = 'github:sync';

    protected $description = 'Zet een GitHub-sync klaar voor alle actieve projecten met een repository';

    public function handle(): int
    {
        // New repositories of the GitHub App installation become projects first (ADR 0021); that job queues their syncs.
        ImportGithubReposJob::dispatch();
        $projects = Project::query()->select('id')->whereNotNull('github_repo')->whereNull('archived_at')->orderBy('number')->get();
        foreach ($projects as $project) {
            SyncGithubIssuesJob::dispatch($project->id);
        }
        $this->info(sprintf('%d sync(s) klaargezet.', $projects->count()));

        return self::SUCCESS;
    }
}
