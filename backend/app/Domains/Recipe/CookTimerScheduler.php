<?php

namespace App\Domains\Recipe;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Plans the push for a step timer of the cook view (ADR 0055). The end time is computed here, from the seconds left
 * the phone reports, so a wrong clock on the phone does not matter. A delayed job cannot be pulled out of the queue,
 * so each plan stores a token in the cache and the job only sends when its token is still the current one: pausing,
 * resetting or starting again replaces or removes the token and the earlier job does nothing.
 */
final class CookTimerScheduler
{
    public static function cacheKey(string $userId, string $recipeId, int $position): string
    {
        return "cook-timer:{$userId}:{$recipeId}:{$position}";
    }

    /** @throws ModelNotFoundException when the recipe or step does not exist (404) */
    public function schedule(User $user, string $recipeId, int $position, int $seconds, ?float $amount): void
    {
        $recipe = Recipe::queryForApi()->findOrFail($recipeId);
        $step = RecipeStep::query()->select(RecipeStep::COLUMNS)->where('recipe_id', $recipe->id)->where('position', $position)->firstOrFail();

        $token = (string) Str::uuid();
        Cache::put(self::cacheKey($user->id, $recipe->id, $position), $token, now()->addSeconds($seconds + 3600));

        // In the address of the cook view the first step is 0, a position starts at 1.
        $path = "/recepten/{$recipe->id}/koken?s=".($position - 1).($amount === null ? '' : '&n='.rtrim(rtrim(number_format($amount, 3, '.', ''), '0'), '.'));
        SendCookTimerJob::dispatch($user->id, $recipe->id, $position, $token, $recipe->title, $step->body, $path)->delay(now()->addSeconds($seconds));
    }

    public function cancel(User $user, string $recipeId, int $position): void
    {
        Cache::forget(self::cacheKey($user->id, $recipeId, $position));
    }
}
