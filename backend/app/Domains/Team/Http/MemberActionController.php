<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Project\ProjectMembers;
use App\Domains\Team\AccountActions;
use App\Domains\Team\Invitations;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The owner's actions on a member account (ADR 0026), each behind a recent password confirmation.
 */
final class MemberActionController
{
    public function __construct(
        private readonly AccountActions $actions,
        private readonly ProjectMembers $members,
    ) {}

    public function block(Request $request, string $user): JsonResponse
    {
        $member = Members::find($user);
        if ($member->blocked_at === null) {
            $this->actions->block($member, $this->owner($request));
        }

        return $this->show($member);
    }

    public function unblock(Request $request, string $user): JsonResponse
    {
        $member = Members::find($user);
        if ($member->blocked_at !== null) {
            $this->actions->unblock($member, $this->owner($request));
        }

        return $this->show($member);
    }

    public function resetTwoFactor(Request $request, string $user): JsonResponse
    {
        $member = Members::find($user);
        $this->actions->resetTwoFactor($member, $this->owner($request));

        return $this->show($member);
    }

    /** Deletes the account (ADR 0034); the owner's own account is never found here (Members::find). */
    public function destroy(Request $request, string $user): Response
    {
        $this->actions->delete(Members::find($user), $this->owner($request));

        return response()->noContent();
    }

    /** A new invitation link (also after a forgotten password); the previous link stops working. */
    public function invite(Request $request, string $user, Invitations $invitations, AuditLog $audit): JsonResponse
    {
        $member = Members::find($user);
        if ($member->blocked_at !== null) {
            return new JsonResponse(['message' => __('team.blocked_no_invite'), 'code' => 'blocked'], 409);
        }
        $link = $invitations->link($member);
        $audit->record('team.invitation_created', $this->owner($request)->id, ['member' => $member->id]);

        return new JsonResponse(['data' => UserResource::make($member, $this->members->projectIdsOf($member->id), $this->members->testerProjectIdsOf($member->id)), 'invitation_url' => $link]);
    }

    private function show(User $member): JsonResponse
    {
        return new JsonResponse(['data' => UserResource::make($member, $this->members->projectIdsOf($member->id), $this->members->testerProjectIdsOf($member->id))]);
    }

    private function owner(Request $request): User
    {
        /** @var User $owner */
        $owner = $request->user();

        return $owner;
    }
}
