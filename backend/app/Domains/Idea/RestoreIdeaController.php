<?php

namespace App\Domains\Idea;

use Illuminate\Http\JsonResponse;

/** Restore an archived idea to the active list. Idempotent. */
final class RestoreIdeaController
{
    public function __invoke(string $idea): JsonResponse
    {
        $model = Idea::findForApi($idea);
        if ($model->archived_at !== null) {
            $model->archived_at = null;
            $model->save();
        }

        return new JsonResponse(['data' => IdeaResource::make($model)]);
    }
}
