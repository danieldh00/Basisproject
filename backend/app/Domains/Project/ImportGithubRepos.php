<?php

namespace App\Domains\Project;

use App\Domains\Github\GithubAppClient;
use App\Domains\Github\GithubAuth;
use App\Domains\Github\GithubSyncFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turns every repository the owner gave the GitHub App into a project with the issue sync on (ADR 0021).
 * A repository already linked to a project by hand is matched instead of duplicated; a repository seen before is
 * left alone (also when its project was deleted). Runs in the queue: after installing and every 5 minutes.
 */
final class ImportGithubRepos
{
    public function __construct(private readonly GithubAuth $auth, private readonly GithubAppClient $client) {}

    /**
     * Returns the ids of the projects created in this run (their first issue sync is queued).
     *
     * @return list<string>
     */
    public function import(): array
    {
        if (! $this->auth->hasInstallation()) {
            return [];
        }
        try {
            $repositories = $this->client->repositories($this->auth->token());
        } catch (GithubSyncFailed $e) {
            Log::warning('GitHub-repositories ophalen mislukt', ['reason' => $e->reason->value]);

            return [];
        }

        $known = GithubRepoImport::query()->select(['id', 'repo_id', 'full_name'])
            ->whereIn('repo_id', array_column($repositories, 'id'))->get()->keyBy('repo_id');
        // Renamed ones first: a new repository may carry a name that another project still has from before the rename.
        usort($repositories, fn (array $a, array $b): int => $known->has($b['id']) <=> $known->has($a['id']));
        $created = [];
        foreach ($repositories as $repository) {
            $import = $known->get($repository['id']);
            try {
                if ($import !== null) {
                    if ($import->full_name !== $repository['full_name']) {
                        $this->followRename($import, $repository['full_name']);
                    }

                    continue;
                }
                $projectId = $this->linkOrCreate($repository);
            } catch (Throwable $e) {
                // One repository that cannot be stored must not stop the others.
                Log::warning('GitHub-repo importeren mislukt', ['repo_id' => $repository['id'], 'error' => $e::class]);

                continue;
            }
            if ($projectId !== null) {
                $created[] = $projectId;
                SyncGithubIssuesJob::dispatch($projectId);
                FetchGithubActivityJob::dispatch($projectId);
            }
        }

        return $created;
    }

    /**
     * Records the repository and returns the id of a newly created project, or null when an existing project with
     * this repository was matched.
     *
     * @param  array{id: int, full_name: string, name: string, description: string|null}  $repository
     */
    private function linkOrCreate(array $repository): ?string
    {
        return DB::transaction(function () use ($repository): ?string {
            $existing = Project::query()->select('id')
                ->whereRaw('lower(github_repo) = ?', [mb_strtolower($repository['full_name'])])->value('id');
            $projectId = is_string($existing) ? $existing : Project::query()->create([
                'name' => mb_substr($repository['name'], 0, 120),
                'description' => $repository['description'],
                'github_repo' => $repository['full_name'],
            ])->id;
            GithubRepoImport::query()->create(['repo_id' => $repository['id'], 'full_name' => $repository['full_name'], 'project_id' => $projectId]);

            return is_string($existing) ? null : $projectId;
        });
    }

    /**
     * A renamed or transferred repository: the project follows, so its issue sync keeps working. A project the owner has
     * linked to another repository since (or to none) keeps that choice.
     */
    private function followRename(GithubRepoImport $import, string $fullName): void
    {
        DB::transaction(function () use ($import, $fullName): void {
            $before = mb_strtolower($import->full_name);
            $import->full_name = $fullName;
            $import->save();
            Project::query()->whereIn('id', GithubRepoImport::query()->select('project_id')->whereKey($import->id))
                ->whereRaw('lower(github_repo) = ?', [$before])
                ->update(['github_repo' => $fullName]);
        });
    }
}
