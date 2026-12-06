<?php

namespace App\Domains\Dashboard;

use App\Domains\Idea\IdeaOverview;
use App\Domains\Project\ProjectOverview;
use Illuminate\Http\JsonResponse;

/**
 * The start screen "Vandaag" (P3): key figures per status, the active projects and the newest ideas, in one
 * read-only request. Builds only on the overview services of other domains, never on their models.
 */
final class ShowDashboardController
{
    /** The start screen shows a short list; the board on /projecten has the rest. */
    private const int ACTIVE_LIMIT = 8;

    private const int IDEAS_LIMIT = 5;

    public function __invoke(ProjectOverview $projects, IdeaOverview $ideas): JsonResponse
    {
        return new JsonResponse([
            'data' => [
                'project_counts' => $projects->countsByStatus(),
                'active_projects' => $projects->active(self::ACTIVE_LIMIT),
                'recent_ideas' => $ideas->recent(self::IDEAS_LIMIT),
            ],
        ]);
    }
}
