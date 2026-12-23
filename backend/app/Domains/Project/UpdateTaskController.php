<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class UpdateTaskController
{
    public function __invoke(UpdateTaskRequest $request, string $project, string $task): JsonResponse
    {
        $projectId = Project::findKeyForApi($project);
        $model = DB::transaction(static function () use ($request, $projectId, $task): Task {
            $model = Task::lockForApi($projectId, $task);
            // GitHub is the source of an issue task's title and open/closed state; its board column is ours.
            // No description of its own either: the issue (behind the link on the card) holds the details.
            foreach (['title', 'description', 'done'] as $field) {
                if ($request->has($field)) {
                    ProjectWork::refuseGithubTask($model, $field);
                }
            }
            $status = $request->has('status') ? $request->enum('status', TaskStatus::class) : null;
            if ($status !== null && ($status === TaskStatus::Done || $model->done_at !== null || $model->reporter_id !== null)) {
                // A reporter's task follows its conversation entirely (ADR 0033); an issue's open column is ours.
                ProjectWork::refuseGithubTask($model, 'status');
            }

            if ($request->has('title')) {
                $model->title = $request->string('title')->trim()->value();
            }
            if ($request->has('description')) {
                $description = $request->string('description')->trim()->value();
                $model->description = $description === '' ? null : $description;
            }
            if ($request->has('position')) {
                $model->position = $request->integer('position');
            }
            if ($request->has('done')) {
                ProjectWork::applyDone($model, $request->boolean('done'));
            }
            $status?->applyTo($model);
            $model->save();

            return $model;
        });

        return new JsonResponse(['data' => TaskResource::make($model)]);
    }
}
