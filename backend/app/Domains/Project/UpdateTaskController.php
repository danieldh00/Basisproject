<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class UpdateTaskController
{
    public function __invoke(UpdateTaskRequest $request, string $project, string $task): JsonResponse
    {
        $model = Task::findForApi(Project::findKeyForApi($project), $task);
        if ($model->github_issue_number !== null && ($request->has('title') || $request->has('done'))) {
            // GitHub is the source for issue tasks (ADR 0017); only their place in the list is ours.
            throw ValidationException::withMessages([($request->has('title') ? 'title' : 'done') => __('tasks.github_managed', ['number' => $model->github_issue_number])]);
        }

        if ($request->has('title')) {
            $model->title = $request->string('title')->trim()->value();
        }
        if ($request->has('position')) {
            $model->position = $request->integer('position');
        }
        if ($request->has('done')) {
            $done = $request->boolean('done');
            // Keep the original time when a done task is marked done again.
            if ($done && $model->done_at === null) {
                $model->done_at = CarbonImmutable::now();
            } elseif (! $done) {
                $model->done_at = null;
            }
        }
        $model->save();

        return new JsonResponse(['data' => TaskResource::make($model)]);
    }
}
