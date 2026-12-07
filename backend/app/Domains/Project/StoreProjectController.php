<?php

namespace App\Domains\Project;

use App\Domains\Tag\TagLinks;
use App\Domains\Tag\TagName;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class StoreProjectController
{
    public function __invoke(StoreProjectRequest $request): JsonResponse
    {
        $tags = TagName::fromValidated($request->validated('tags'));
        $project = DB::transaction(function () use ($request, $tags): Project {
            /** @var array<string, mixed> $attributes */
            $attributes = $request->safe()->except('tags');
            $project = Project::query()->create($attributes);
            if ($tags !== null) {
                TagLinks::setForProject($project->id, $tags);
            }

            return $project;
        });
        if ($project->github_repo !== null) {
            SyncGithubIssuesJob::dispatch($project->id);
            FetchGithubActivityJob::dispatch($project->id);
        }

        // `number` is filled by the database (identity column).
        return new JsonResponse(['data' => ProjectResource::make(Project::findForApi($project->id))], 201);
    }
}
