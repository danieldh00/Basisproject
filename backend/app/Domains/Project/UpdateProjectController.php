<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

final class UpdateProjectController
{
    public function __invoke(UpdateProjectRequest $request, string $project): JsonResponse
    {
        $model = Project::findForApi($project);
        $model->fill($request->validated())->save();

        return new JsonResponse(['data' => ProjectResource::make($model)]);
    }
}
