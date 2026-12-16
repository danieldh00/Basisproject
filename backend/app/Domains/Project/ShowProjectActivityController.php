<?php

namespace App\Domains\Project;

use App\Domains\RepoContext\ProjectRepoSnapshot;
use App\Domains\RepoContext\RepoSnapshotResource;
use Illuminate\Http\JsonResponse;

/**
 * The full GitHub activity of one project for the side panel (ADR 0022), with the state of the repository snapshot for Claude (ADR 0052). `data` is null while nothing was fetched
 * yet or the project has no (or another) repository; an unknown project is a 404.
 */
final class ShowProjectActivityController
{
    public function __invoke(string $project): JsonResponse
    {
        $model = Project::query()->select(['id', 'github_repo'])->findOrFail($project);
        $activity = $model->github_repo === null ? null : ProjectGithubActivity::query()
            ->select(ProjectGithubActivity::COLUMNS)
            ->where('project_id', $model->id)
            ->where('github_repo', $model->github_repo)
            ->first();

        $snapshot = $model->github_repo === null ? null : ProjectRepoSnapshot::query()
            ->select(RepoSnapshotResource::COLUMNS)
            ->where('project_id', $model->id)
            ->where('github_repo', $model->github_repo)
            ->first();

        return new JsonResponse(['data' => $activity === null ? null : ProjectActivityResource::make($activity) + ['repo_snapshot' => RepoSnapshotResource::make($snapshot)]]);
    }
}
