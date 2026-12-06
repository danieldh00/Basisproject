<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Archive a project. Archiving replaces deleting: nothing is ever removed.
 * Idempotent: archiving an archived project keeps the original archived_at.
 */
final class ArchiveProjectController
{
    public function __invoke(string $project): JsonResponse
    {
        $model = Project::findForApi($project);
        if ($model->archived_at === null) {
            $model->archived_at = CarbonImmutable::now();
            $model->save();
        }

        return new JsonResponse(['data' => ProjectResource::make($model)]);
    }
}
