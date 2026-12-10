<?php

namespace App\Domains\Account;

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

        return new JsonResponse(['data' => ['notify_questions' => $user->notify_questions]]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $input = $request->validate(['notify_questions' => ['required', 'boolean']]);
        $user->forceFill(['notify_questions' => (bool) $input['notify_questions']])->save();

        return new JsonResponse(['data' => ['notify_questions' => $user->notify_questions]]);
    }
}
