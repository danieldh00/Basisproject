<?php

namespace App\Providers;

use App\Domains\Audit\RecordAuthEvents;
use App\Domains\Auth\UpdateUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/**
 * Headless Fortify for the SPA (ADR 0009): sign-in, TOTP 2FA with recovery codes, password change.
 */
final class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);

        // ASVS 2.2.1: slow down guessing. Per account+IP, and per IP over all accounts.
        RateLimiter::for('login', function (Request $request): array {
            $email = Str::lower($request->string(Fortify::username())->toString());

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('two-factor', function (Request $request): Limit {
            $loginId = $request->session()->get('login.id');

            return Limit::perMinute(5)->by(is_string($loginId) ? $loginId : 'ip:'.$request->ip());
        });

        Event::subscribe(RecordAuthEvents::class);
    }
}
