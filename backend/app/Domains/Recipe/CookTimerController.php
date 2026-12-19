<?php

namespace App\Domains\Recipe;

use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Push when a step timer of the cook view ends (ADR 0055); the phone only says start or stop. */
final class CookTimerController
{
    public function __construct(private readonly CookTimerScheduler $timers) {}

    public function store(CookTimerRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $amount = $request->input('amount');
        $this->timers->schedule($user, $request->string('recipe_id')->toString(), $request->integer('position'), $request->integer('seconds'), is_numeric($amount) ? (float) $amount : null);

        return new JsonResponse(['data' => ['scheduled' => true]]);
    }

    public function destroy(CookTimerRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->timers->cancel($user, $request->string('recipe_id')->toString(), $request->integer('position'));

        return new JsonResponse(['data' => ['scheduled' => false]]);
    }
}
