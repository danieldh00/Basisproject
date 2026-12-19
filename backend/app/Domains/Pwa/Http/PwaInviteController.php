<?php

namespace App\Domains\Pwa\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Pwa\PwaInviteMail;
use App\Domains\Pwa\PwaSettings;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Sends one user the mail with the link to the mobile app and the install steps (ADR 0053). Owner only. Only for
 * someone who can use the app: not a builder, not blocked, and with at least one part linked to their role.
 */
final class PwaInviteController
{
    public function __construct(private readonly PwaSettings $settings) {}

    public function __invoke(Request $request, string $user, AuditLog $audit): JsonResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        $target = User::query()->select(['id', 'name', 'email', 'role', 'blocked_at', 'deleted_at'])->whereKey($user)->whereNull('deleted_at')->first();
        if ($target === null) {
            abort(404);
        }
        if ($target->role === UserRole::Builder || $target->blocked_at !== null || $this->settings->visibleParts($target) === []) {
            throw ValidationException::withMessages(['user' => __('pwa.cannot_invite')]);
        }

        Mail::to($target->email)->send(new PwaInviteMail(rtrim(config()->string('app.url'), '/').'/pwa/'));
        $audit->record('pwa.invite_sent', $owner->id, ['user_id' => $target->id]);

        return new JsonResponse(['data' => ['sent' => true]]);
    }
}
