<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * "Nu synchroniseren": queues a sync and answers 202 with the project as it is now.
 * The SPA reloads the project until github_synced_at or github_sync_error changes.
 */
final class StartGithubSyncController
{
    public function __invoke(string $project): JsonResponse
    {
        $model = Project::findForApi($project);
        if ($model->github_repo === null) {
            throw ValidationException::withMessages(['github_repo' => __('github.no_repo')]);
        }
        SyncGithubIssuesJob::dispatch($model->id);
        // The same button refreshes the activity block (ADR 0022).
        FetchGithubActivityJob::dispatch($model->id);

        return new JsonResponse(['data' => ProjectResource::make($model)], 202);
    }
}
