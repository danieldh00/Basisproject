<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Project\ProjectMembers;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Renames a member, changes their role (member or builder) or their projects. Taking a project away works at once: every request checks access.
 */
final class UpdateUserController
{
    public function __invoke(UpdateUserRequest $request, string $user, ProjectMembers $members, AuditLog $audit): JsonResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        $member = Members::find($user);

        DB::transaction(function () use ($request, $member, $members, $audit, $owner): void {
            if ($request->has('name')) {
                $name = trim($request->string('name')->value());
                if ($name !== $member->name) {
                    $member->forceFill(['name' => $name])->save();
                    $audit->record('team.user_renamed', $owner->id, ['member' => $member->id]);
                }
            }
            if ($request->has('role')) {
                $role = UserRole::from($request->string('role')->value());
                if ($role !== $member->role) {
                    $member->forceFill(['role' => $role])->save();
                    $audit->record('team.role_changed', $owner->id, ['member' => $member->id, 'role' => $role->value]);
                }
            }
            if ($request->has('project_ids')) {
                /** @var list<string> $projectIds */
                $projectIds = $request->validated('project_ids');
                $changes = $members->sync($member->id, $projectIds);
                if ($changes['added'] !== [] || $changes['removed'] !== []) {
                    $audit->record('team.projects_changed', $owner->id, [
                        'member' => $member->id,
                        'added' => implode(',', $changes['added']),
                        'removed' => implode(',', $changes['removed']),
                    ]);
                }
            }
        });

        return new JsonResponse(['data' => UserResource::make($member, $members->projectIdsOf($member->id))]);
    }
}
