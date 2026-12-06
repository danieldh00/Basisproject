<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Archive (POST) or restore (DELETE) a project. Archiving replaces deleting: nothing is ever removed.
 * Idempotent: archiving an archived project keeps the original archived_at.
 */
final class ArchiveProjectController
{
    public function __invoke(Request $request, string $project): JsonResponse
    {
        $model = Project::findForApi($project);
        if ($request->isMethod('DELETE')) {
            $model->archived_at = null;
        } elseif ($model->archived_at === null) {
            $model->archived_at = CarbonImmutable::now();
        }
        $model->save();

        return new JsonResponse(['data' => ProjectResource::make($model)]);
    }
}
