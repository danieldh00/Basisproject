<?php

namespace App\Domains\Recipe;

use App\Domains\Push\PushNotifier;
use App\Domains\Push\PushTopic;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

/** Runs when a step timer ends and pushes it, unless the timer was paused, reset or replaced meanwhile (ADR 0055). */
final class SendCookTimerJob implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $userId,
        public readonly string $recipeId,
        public readonly int $position,
        public readonly string $token,
        public readonly string $title,
        public readonly string $stepBody,
        public readonly string $path,
    ) {}

    public function handle(PushNotifier $notifier): void
    {
        $key = CookTimerScheduler::cacheKey($this->userId, $this->recipeId, $this->position);
        if (Cache::get($key) !== $this->token) {
            return;
        }
        Cache::forget($key);

        $user = User::query()->select(['id', 'name', 'email', 'role', 'two_factor_confirmed_at', 'blocked_at', 'deleted_at', 'created_at', 'updated_at'])->find($this->userId);
        if ($user === null) {
            return;
        }
        $notifier->notify($user, PushTopic::CookTimers, 'Timer klaar: '.$this->title, 'Stap '.$this->position.': '.$this->stepBody, $this->path, "cook-{$this->recipeId}-{$this->position}");
    }
}
