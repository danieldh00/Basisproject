<?php

namespace App\Domains\Idea;

use App\Domains\Tag\TagLinks;
use App\Domains\Tag\TagName;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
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

        $tags = TagName::fromValidated($data['tags'] ?? null);
        unset($data['tags']);
        DB::transaction(function () use ($model, $data, $tags): void {
            $model->fill($data)->save();
            // A change of tags alone is a change too: it moves the item up in "most recently changed".
            if ($tags !== null && TagLinks::setForIdea($model->id, $tags) && ! $model->wasChanged()) {
                $model->touch();
            }
        });

        return new JsonResponse(['data' => IdeaResource::make($model)]);
    }
}
