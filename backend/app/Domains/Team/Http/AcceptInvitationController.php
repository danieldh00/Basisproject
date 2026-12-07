<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\Invitations;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * The invited member chooses a password. Afterwards they sign in as usual and must set up 2FA first.
 * One answer for unknown, used and expired links, so the route reveals nothing about accounts.
 */
final class AcceptInvitationController
{
    public function __invoke(AcceptInvitationRequest $request, Invitations $invitations, AuditLog $audit): JsonResponse
    {
        $user = $invitations->accept(
            $request->string('email')->value(),
            $request->string('token')->value(),
            $request->string('password')->value(),
        );
        if ($user === null) {
            throw ValidationException::withMessages(['token' => __('team.invitation_invalid')]);
        }
        $audit->record('team.invitation_accepted', $user->id);

        return new JsonResponse(['data' => ['accepted' => true]]);
    }
}
