<?php

namespace App\Domains\Tag;

use Illuminate\Http\JsonResponse;

final class UpdateTagController
{
    public function __invoke(UpdateTagRequest $request, string $tag): JsonResponse
    {
        $model = Tag::query()->select(Tag::COLUMNS)->findOrFail($tag);
        $model->fill($request->validated())->save();

        return new JsonResponse(['data' => TagResource::find($model->id)]);
    }
}
