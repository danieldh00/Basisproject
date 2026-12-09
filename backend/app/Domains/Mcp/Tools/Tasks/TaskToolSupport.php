<?php

namespace App\Domains\Mcp\Tools\Tasks;

use App\Domains\Mcp\McpInput;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Project\ProjectWork;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Shared steps of the task tools for builders (ADR 0037): the acting user, the projects they may see, and a project
 * reference resolved within those projects. A project outside them, or for a builder an archived one, is "not found",
 * as if it did not exist.
 */
trait TaskToolSupport
{
    /** The signed-in user; /mcp always has one (auth:api runs first). */
    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    /**
     * Ids of the projects the user may see; null for the owner (every project).
     *
     * @return list<string>|null
     */
    private function visibleProjects(Request $request): ?array
    {
        $user = $this->actor($request);

        return $user->isOwner() ? null : app(ProjectMembers::class)->projectIdsOf($user->id);
    }

    /** The project id for the `project` argument within the user's projects, or a tool error with the choices. */
    private function projectFrom(Request $request, string $reference): string|Response
    {
        $within = $this->visibleProjects($request);
        $projectId = ProjectWork::resolve($reference, $within);
        // An archived project is finished work: for a builder it does not exist (a code or id would still resolve it).
        if ($projectId !== null && $within !== null && Project::query()->whereKey($projectId)->whereNotNull('archived_at')->exists()) {
            $projectId = null;
        }
        if ($projectId !== null) {
            return $projectId;
        }
        $choices = app(ProjectWork::class)->choices($within);

        return Response::error(__('mcp.project_not_found').($choices === [] ? '' : ' Kies uit: '.implode(', ', $choices).'.'));
    }

    /**
     * The task id argument in lower case (ids are stored that way).
     *
     * @param  array<string, mixed>  $input
     */
    private static function taskId(array $input): string
    {
        return strtolower(McpInput::string($input, 'task') ?? '');
    }
}
