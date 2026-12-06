<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

/** Restore an archived project to the active list. Idempotent. */
final class RestoreProjectController
{
    public function __invoke(string $project): JsonResponse
    {
        $model = Project::findForApi($project);
        if ($model->archived_at !== null) {
            $model->archived_at = null;
            $model->save();
        }

        return new JsonResponse(['data' => ProjectResource::make($model)]);
    }
}
