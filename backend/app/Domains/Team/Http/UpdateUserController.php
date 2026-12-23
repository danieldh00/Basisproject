<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\BuilderTokens\BuilderTokens;
use App\Domains\Project\ProjectMembers;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Renames a member, changes their role, their projects or the projects they are tester of (ADR 0076). Taking a project away works at once: every request checks access.
 */
final class UpdateUserController
{
    public function __invoke(UpdateUserRequest $request, string $user, ProjectMembers $members, BuilderTokens $builderTokens, AuditLog $audit): JsonResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        $member = Members::find($user);

        DB::transaction(function () use ($request, $member, $members, $builderTokens, $audit, $owner): void {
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
                    // A builder token belongs to the builder role: becoming a builder again later needs a new token.
                    $audit->record('team.role_changed', $owner->id, ['member' => $member->id, 'role' => $role->value, 'builder_tokens' => $builderTokens->revokeAllOf($member->id)]);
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
            // Only a member can be tester (ADR 0076): another role loses the mark, also when it becomes a member again later.
            $isMember = $member->role === UserRole::Member;
            if (! $isMember || $request->has('tester_project_ids')) {
                /** @var list<string> $testerIds */
                $testerIds = $isMember ? $request->validated('tester_project_ids') : [];
                $changes = $members->syncTester($member->id, $testerIds);
                if ($changes['added'] !== [] || $changes['removed'] !== []) {
                    $audit->record('team.tester_changed', $owner->id, [
                        'member' => $member->id,
                        'added' => implode(',', $changes['added']),
                        'removed' => implode(',', $changes['removed']),
                    ]);
                }
            }
        });

        return new JsonResponse(['data' => UserResource::make($member, $members->projectIdsOf($member->id), $members->testerProjectIdsOf($member->id))]);
    }
}
