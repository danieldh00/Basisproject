<?php

namespace App\Domains\Account;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Overal elders uitloggen" (ADR 0029): withdraws "Ingelogd blijven" on every device by rotating the remember token, and
 * ends the user's other sessions. The current session stays signed in. Meant for a lost or shared device.
 */
final class EndOtherSessionsController
{
    public function __invoke(Request $request, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // A new token makes every remember cookie, also the one of this browser, worthless.
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        $sessions = 0;
        if (config('session.driver') === 'database') {
            $sessions = DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        // This browser's own remember cookie no longer matches; drop it so it does not keep being tried.
        $guard = Auth::guard('web');
        if ($guard instanceof SessionGuard) {
            Cookie::queue(Cookie::forget($guard->getRecallerName()));
        }

        $audit->record('auth.other_sessions_ended', $user->id, ['sessions' => $sessions]);

        return new JsonResponse(['ended_sessions' => $sessions]);
    }
}
