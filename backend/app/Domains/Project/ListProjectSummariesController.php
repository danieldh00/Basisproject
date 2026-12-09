<?php

namespace App\Domains\Project;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Task figures and the most important open tasks per project, for the projects overview (ADR 0036). A member gets only
 * the projects shared with them.
 */
final class ListProjectSummariesController
{
    public function __invoke(Request $request, ProjectSummaries $summaries): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return new JsonResponse(['data' => $summaries->for($user)]);
    }
}
