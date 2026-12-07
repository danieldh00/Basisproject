<?php

namespace App\Domains\Project;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Imports the repositories of the GitHub App installation as projects (ADR 0021). Queued after installing (event
 * GithubInstallationLinked) and by the scheduler every 5 minutes. One at a time.
 */
final class ImportGithubReposJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function handle(ImportGithubRepos $import): void
    {
        $import->import();
    }
}
