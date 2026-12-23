<?php

namespace App\Domains\Project;

use App\Domains\Audit\AuditLog;
use App\Domains\Tag\TagLinks;
use App\Domains\Tag\TagName;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class UpdateProjectController
{
    public function __invoke(UpdateProjectRequest $request, string $project, AuditLog $audit): JsonResponse
    {
        $model = Project::findForApi($project);
        /** @var array<string, mixed> $attributes */
        $attributes = $request->safe()->except('tags');
        // A status picked by hand stops the automatic status, unless the request says otherwise.
        if (isset($attributes['status']) && ! isset($attributes['status_auto'])) {
            $attributes['status_auto'] = false;
        }
        $model->fill($attributes);
        $tags = TagName::fromValidated($request->validated('tags'));
        // GitHub treats owner/name case-insensitively: a casing fix keeps the issue tasks (and their order).
        $original = $model->getOriginal('github_repo');
        $repoEdited = $model->isDirty('github_repo');
        $repoChanged = $repoEdited
            && mb_strtolower($model->github_repo ?? '') !== mb_strtolower(is_string($original) ? $original : '');

        DB::transaction(function () use ($model, $repoChanged, $tags, $original, $audit, $request): void {
            if ($repoChanged) {
                // Same lock as GithubIssueSync::apply(), so a running sync of the old repository cannot write after this.
                DB::table('projects')->where('id', $model->id)->lockForUpdate()->value('id');
                // Issue tasks belong to the old repository; work done on them here stays (ADR 0089). App tasks stay too.
                $tasks = GithubTaskRelease::from($model->id, is_string($original) ? $original : '');
                $userId = $request->user()?->getAuthIdentifier();
                $audit->record('project.repository_changed', is_string($userId) ? $userId : null, ['project' => $model->id, 'tasks_kept' => $tasks['kept'], 'tasks_removed' => $tasks['removed']]);
                $model->github_synced_at = null;
                $model->github_sync_attempted_at = null;
                $model->github_sync_error = null;
            }
            $model->save();
            // A change of tags alone is a change too: it moves the item up in "most recently changed".
            if ($tags !== null && TagLinks::setForProject($model->id, $tags) && ! $model->wasChanged()) {
                $model->touch();
            }
        });

        if ($repoChanged && $model->github_repo !== null) {
            SyncGithubIssuesJob::dispatch($model->id);
        }
        // The activity is stored per exact repository name, so a casing fix also needs a fresh fetch.
        if ($repoEdited && $model->github_repo !== null) {
            FetchGithubActivityJob::dispatch($model->id);
        }

        // Reload: task counts may have changed with the repository.
        return new JsonResponse(['data' => ProjectResource::make($repoChanged ? Project::findForApi($model->id) : $model)]);
    }
}
