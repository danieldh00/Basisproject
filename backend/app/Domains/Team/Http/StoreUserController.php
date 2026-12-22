<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Project\ProjectMembers;
use App\Domains\Team\Invitations;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a member with access to the chosen projects and returns a one-time invitation link (shown once).
 * The member has a random password until they accept the invitation, so nobody can sign in before that.
 */
final class StoreUserController
{
    public function __invoke(StoreUserRequest $request, ProjectMembers $members, Invitations $invitations, AuditLog $audit): JsonResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        /** @var list<string> $projectIds */
        $projectIds = $request->validated('project_ids');
        /** @var list<string> $testerIds */
        $testerIds = $request->validated('tester_project_ids', []);

        [$member, $link] = DB::transaction(function () use ($request, $members, $invitations, $audit, $owner, $projectIds, $testerIds): array {
            $member = (new User)->forceFill([
                'name' => trim($request->string('name')->value()),
                'email' => $request->string('email')->value(),
                'password' => Str::password(40),
                'role' => UserRole::from($request->string('role')->value()),
            ]);
            $member->save();
            $members->sync($member->id, $projectIds);
            $testing = $member->role === UserRole::Member ? $members->syncTester($member->id, $testerIds)['added'] : [];
            $audit->record('team.user_created', $owner->id, [
                'member' => $member->id,
                'role' => $member->role->value,
                'projects' => count($projectIds),
                'tester' => implode(',', $testing),
            ]);

            return [$member, $invitations->link($member)];
        });

        $fresh = Members::find($member->id);

        return new JsonResponse([
            'data' => UserResource::make($fresh, $members->projectIdsOf($fresh->id), $members->testerProjectIdsOf($fresh->id)),
            'invitation_url' => $link,
        ], 201);
    }
}
