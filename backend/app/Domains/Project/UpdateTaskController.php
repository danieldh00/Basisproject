<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

final class UpdateTaskController
{
    public function __invoke(UpdateTaskRequest $request, string $project, string $task): JsonResponse
    {
        $model = Task::findForApi(Project::findKeyForApi($project), $task);
        if ($request->has('title') || $request->has('done')) {
            ProjectWork::refuseGithubTask($model, $request->has('title') ? 'title' : 'done');
        }

        if ($request->has('title')) {
            $model->title = $request->string('title')->trim()->value();
        }
        if ($request->has('position')) {
            $model->position = $request->integer('position');
        }
        if ($request->has('done')) {
            ProjectWork::applyDone($model, $request->boolean('done'));
        }
        $model->save();

        return new JsonResponse(['data' => TaskResource::make($model)]);
    }
}
