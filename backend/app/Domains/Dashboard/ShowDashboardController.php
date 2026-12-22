<?php

namespace App\Domains\Dashboard;

use App\Domains\ExternalSource\SourceOverview;
use App\Domains\Idea\IdeaOverview;
use App\Domains\Lists\ListOverview;
use App\Domains\Project\ProjectOverview;
use App\Domains\Recipe\RecipeCatalog;
use App\Domains\Report\Reports;
use App\Domains\Wine\WineCatalog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The start screen: one button per part of the dashboard, each with a line of figures, in one read-only request.
 * Builds only on the overview services of other domains, never on their models.
 */
final class ShowDashboardController
{
    public function __invoke(
        Request $request,
        ProjectOverview $projects,
        IdeaOverview $ideas,
        Reports $reports,
        ListOverview $lists,
        RecipeCatalog $recipes,
        WineCatalog $wines,
        SourceOverview $sources,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return new JsonResponse([
            'data' => [
                'lists' => $lists->counts($user),
                'tasks' => ['open' => $reports->openCount($user), 'waiting' => $reports->waitingCount($user)],
                'recipes' => $recipes->count(),
                'bottles' => $wines->bottleCount(),
                'active_projects' => $projects->countsByStatus()['active'],
                'open_ideas' => $ideas->openCount(),
                'sources' => $sources->count(),
            ],
        ]);
    }
}
