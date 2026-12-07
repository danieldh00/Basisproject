<?php

namespace App\Domains\Tag;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class UpdateTagController
{
    public function __invoke(UpdateTagRequest $request, string $tag): JsonResponse
    {
        $model = Tag::query()->select(Tag::COLUMNS)->findOrFail($tag);

        try {
            $model->fill($request->validated())->save();
        } catch (UniqueConstraintViolationException) {
            // The name was taken between validation and saving (another rename or a tag created by linking).
            throw ValidationException::withMessages(['name' => __('validation.unique', ['attribute' => 'name'])]);
        }

        return new JsonResponse(['data' => TagResource::find($model->id)]);
    }
}
