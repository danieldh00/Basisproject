<?php

namespace App\Domains\Monitor\Http;

use App\Domains\Monitor\Monitor;
use App\Domains\Project\ProjectMembers;
use App\Domains\Project\ProjectWork;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The monitors the user may see (ADR 0071): the owner all, a member only those of the projects shared with them. Also
 * for the mobile app's Status screen. Optional `project_id` narrows it to one project.
 */
final class ListMonitorsController
{
    public function __invoke(Request $request, ProjectMembers $members, ProjectWork $work): JsonResponse
    {
        $filter = $request->validate(['project_id' => ['sometimes', 'uuid']]);
        $user = $request->user();
        $owner = $user instanceof User && $user->isOwner();

        $query = Monitor::query()->select(Monitor::COLUMNS)->orderBy('name')->limit(Monitor::MAX);
        if (! $owner) {
            $query->whereIn('project_id', $user instanceof User ? $members->projectIdsOf($user->id) : []);
        }
        if (isset($filter['project_id'])) {
            $query->where('project_id', $filter['project_id']);
        }

        return new JsonResponse(['data' => MonitorResource::collection(array_values($query->get()->all()), $owner, $work)]);
    }
}
