<?php

namespace App\Domains\Account;

use App\Domains\Microsoft\MicrosoftConnection;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's own notification switch (ADR 0044): mail when a question waits for them.
 */
final class NotificationsController
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->answer($user);
    }

    public function update(UpdateNotificationsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['notify_questions' => $request->boolean('notify_questions')])->save();

        return $this->answer($user);
    }

    /** The switch plus whether a mail reply works (the Microsoft 365 koppeling is active, ADR 0045). */
    private function answer(User $user): JsonResponse
    {
        return new JsonResponse(['data' => [
            'notify_questions' => $user->notify_questions,
            'reply_by_mail' => MicrosoftConnection::verifiedMailbox() !== null,
        ]]);
    }
}
