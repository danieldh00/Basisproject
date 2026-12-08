<?php

namespace App\Domains\Idea;

use App\Domains\Tag\TagLinks;
use App\Domains\Tag\TagName;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class StoreIdeaController
{
    public function __invoke(StoreIdeaRequest $request): JsonResponse
    {
        $tags = TagName::fromValidated($request->validated('tags'));
        $idea = DB::transaction(function () use ($request, $tags): Idea {
            /** @var array<string, mixed> $attributes */
            $attributes = $request->safe()->except('tags');
            $idea = Idea::query()->create($attributes);
            if ($tags !== null) {
                TagLinks::setForIdea($idea->id, $tags);
            }

            return $idea;
        });

        // `number` is filled by the database (identity column).
        return new JsonResponse(['data' => IdeaResource::make(Idea::findForApi($idea->id))], 201);
    }
}
