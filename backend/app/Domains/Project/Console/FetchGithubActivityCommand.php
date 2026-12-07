<?php

namespace App\Domains\Project\Console;

use App\Domains\Project\FetchGithubActivityJob;
use App\Domains\Project\Project;
use Illuminate\Console\Command;

/**
 * Scheduled every 10 minutes (routes/console.php): one activity fetch per active project with a repository (ADR 0022).
 * About six GitHub calls per project, far below the installation's 5,000 per hour.
 */
final class FetchGithubActivityCommand extends Command
{
    protected $signature = 'github:activity';

    protected $description = 'Zet het ophalen van GitHub-activiteit klaar voor alle actieve projecten met een repository';

    public function handle(): int
    {
        $projects = Project::query()->select('id')->whereNotNull('github_repo')->whereNull('archived_at')->orderBy('number')->get();
        foreach ($projects as $project) {
            FetchGithubActivityJob::dispatch($project->id);
        }
        $this->info(sprintf('%d ophaalactie(s) klaargezet.', $projects->count()));

        return self::SUCCESS;
    }
}
