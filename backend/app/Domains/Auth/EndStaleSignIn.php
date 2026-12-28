<?php

namespace App\Domains\Auth;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A sign-in that waits for the code belongs to no user yet, so ending the sessions of an account does not reach it. That
 * is why the password step leaves a stamp of the account in the session, and the code step only counts while it still
 * fits: a new password, a 2FA reset, a block, "Overal elders uitloggen" and the emergency brake all change it.
 */
final class EndStaleSignIn
{
    private const string STAMP = 'login.stamp';

    /** After a correct password, for an account that has to give a code. */
    public static function remember(Request $request, User $user): void
    {
        $request->session()->put(self::STAMP, self::stamp($user));
    }

    /** What the limit on codes counts: the account as it was at the password step, so a new password gets new attempts. */
    public static function limitKey(Request $request): ?string
    {
        $id = $request->session()->get('login.id');
        $stamp = $request->session()->get(self::STAMP);

        return is_string($id) ? $id.':'.(is_string($stamp) ? $stamp : '') : null;
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->routeIs('two-factor.login.store') ? $request->session()->get('login.id') : null;
        if (! is_string($id)) {
            return $next($request);
        }
        $user = User::query()->select(['id', 'password', 'two_factor_secret', 'remember_token', 'blocked_at'])->whereKey($id)->first();
        $stamp = $request->session()->get(self::STAMP);
        if ($user !== null && is_string($stamp) && hash_equals(self::stamp($user), $stamp)) {
            return $next($request);
        }
        $request->session()->forget('login');
        $message = __('auth.sign_in_ended');

        return new JsonResponse(['message' => $message, 'errors' => ['code' => [$message]]], 422);
    }

    private static function stamp(User $user): string
    {
        return hash('sha256', implode('|', [$user->password, $user->two_factor_secret, $user->remember_token, $user->blocked_at?->getTimestamp()]));
    }
}
