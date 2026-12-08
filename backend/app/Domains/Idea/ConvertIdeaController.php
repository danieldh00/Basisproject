<?php

namespace App\Domains\Idea;

use App\Domains\Project\ProjectLinks;
use App\Domains\Tag\TagLinks;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Convert an idea into a new project (planned, normal priority) with the idea's title, description and tags.
 * The idea keeps existing, linked to the project, so its history stays. One project per idea: a second
 * convert is a 409, also when two requests race (row lock).
 */
final class ConvertIdeaController
{
    public function __invoke(string $idea): JsonResponse
    {
        $conflict = DB::transaction(function () use ($idea): ?string {
            $model = Idea::query()->select(Idea::COLUMNS)->lockForUpdate()->findOrFail($idea);
            if ($model->status === IdeaStatus::Converted) {
                return 'already_converted';
            }
            if ($model->archived_at !== null) {
                return 'archived';
            }

            $projectId = ProjectLinks::create($model->title, $model->description);
            $tagNames = array_column(TagLinks::forIdeas([$model->id])[$model->id] ?? [], 'name');
            if ($tagNames !== []) {
                TagLinks::setForProject($projectId, $tagNames);
            }

            $model->forceFill([
                'status' => IdeaStatus::Converted,
                'project_id' => $projectId,
                'converted_at' => CarbonImmutable::now(),
            ])->save();

            return null;
        });

        if ($conflict !== null) {
            return new JsonResponse(['message' => __("ideas.{$conflict}"), 'code' => $conflict], 409);
        }

        return new JsonResponse(['data' => IdeaResource::make(Idea::findForApi($idea))], 201);
    }
}
