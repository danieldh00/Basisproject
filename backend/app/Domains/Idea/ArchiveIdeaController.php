<?php

namespace App\Domains\Idea;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Archive an idea. Archiving replaces deleting: nothing is ever removed.
 * Idempotent: archiving an archived idea keeps the original archived_at.
 */
final class ArchiveIdeaController
{
    public function __invoke(string $idea): JsonResponse
    {
        $model = Idea::findForApi($idea);
        if ($model->archived_at === null) {
            $model->archived_at = CarbonImmutable::now();
            $model->save();
        }

        return new JsonResponse(['data' => IdeaResource::make($model)]);
    }
}
