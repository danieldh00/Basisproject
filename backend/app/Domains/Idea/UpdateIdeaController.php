<?php

namespace App\Domains\Idea;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class UpdateIdeaController
{
    public function __invoke(UpdateIdeaRequest $request, string $idea): JsonResponse
    {
        $model = Idea::findForApi($idea);
        $data = $request->validated();

        // A converted idea stays converted: its status is tied to the project link (ideas_converted_check).
        if ($model->status === IdeaStatus::Converted && array_key_exists('status', $data)) {
            throw ValidationException::withMessages(['status' => __('ideas.converted_status_locked')]);
        }

        $model->fill($data)->save();

        return new JsonResponse(['data' => IdeaResource::make($model)]);
    }
}
