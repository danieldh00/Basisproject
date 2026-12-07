<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\Invitations;
use App\Models\User;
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
        $email = $request->string('email')->value();
        if (! $invitations->accept($email, $request->string('token')->value(), $request->string('password')->value())) {
            throw ValidationException::withMessages(['token' => __('team.invitation_invalid')]);
        }
        $userId = User::query()->where('email', mb_strtolower($email))->value('id');
        $audit->record('team.invitation_accepted', is_string($userId) ? $userId : null);

        return new JsonResponse(['data' => ['accepted' => true]]);
    }
}
