<?php

namespace App\Domains\Project;

use App\Domains\Report\ReportTasks;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The tasks of a project in list order, with its sections (ADR 0031) and what the cards of reports show (ADR 0033).
 */
final class ListTasksController
{
    public function __invoke(Request $request, string $project, ReportTasks $reportTasks): JsonResponse
    {
        $projectId = Project::findKeyForApi($project);
        $tasks = Task::forProject($projectId)->limit(Task::MAX_PER_PROJECT)->get();
        $sections = TaskSection::forProject($projectId)->limit(TaskSection::MAX_PER_PROJECT)->get();

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return new JsonResponse([
            'data' => $tasks->map(TaskResource::make(...))->all(),
            'sections' => $sections->map(TaskSectionResource::make(...))->all(),
            // An object, also when empty: the SPA reads it as a map from report id to card details.
            'reports' => (object) $reportTasks->cardsFor($user, array_values(array_filter($tasks->pluck('report_id')->all(), is_string(...)))),
        ]);
    }
}
