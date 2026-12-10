<?php

namespace App\Domains\Project;

use Illuminate\Http\JsonResponse;

/**
 * Drag and drop: put a task in a section before another task, or at the end of that section.
 * GitHub tasks may move too: only their title and state belong to GitHub (ADR 0017).
 */
final class MoveTaskController
{
    public function __invoke(MoveTaskRequest $request, string $project, string $task, TaskOrganizer $organizer): JsonResponse
    {
        $section = $request->input('section_id');
        $before = $request->input('before_id');
        $moved = $organizer->moveTask(
            Project::findKeyForApi($project),
            $task,
            is_string($section) ? strtolower($section) : null,
            is_string($before) ? strtolower($before) : null,
        );

        return new JsonResponse(['data' => $moved]);
    }
}
