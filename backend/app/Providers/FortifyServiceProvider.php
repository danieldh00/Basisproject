<?php

namespace App\Providers;

use App\Domains\Audit\AuditLog;
use App\Domains\Audit\FailedPasswordConfirmationResponse;
use App\Domains\Audit\RecordAuthEvents;
use App\Domains\Auth\DummyHash;
use App\Domains\Auth\EndStaleSignIn;
use App\Domains\Auth\NotifyOwnerOfSecurityChanges;
use App\Domains\Auth\SecurityChangeMail;
use App\Domains\Auth\UpdateUserPassword;
use App\Models\User;
use App\Support\ClientNetwork;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordConfirmationResponse as FailedPasswordConfirmationResponseContract;
use Laravel\Fortify\Fortify;

/**
 * Headless Fortify for the SPA (ADR 0009): sign-in, TOTP 2FA with recovery codes, password change.
 */
final class FortifyServiceProvider extends ServiceProvider
{
    /** Wrong passwords for one account within an hour. A person who forgot theirs stays far below this. */
    private const int GUESSES_BEFORE_MAIL = 50;

    public function register(): void
    {
        // In register(), so it is bound before any provider's boot() could resolve the contract.
        $this->app->singleton(FailedPasswordConfirmationResponseContract::class, FailedPasswordConfirmationResponse::class);
    }

    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);

        // Fortify's own check, plus: a blocked account cannot sign in (ADR 0026). Same answer as a wrong password.
        Fortify::authenticateUsing(static function (Request $request): ?User {
            $email = $request->input(Fortify::username());
            $password = $request->input('password');
            if (! is_string($email) || ! is_string($password)) {
                return null;
            }
            // Full row on purpose (exception to "no SELECT *"): this model becomes the signed-in user for the session,
            // the 2FA challenge and the login events, as in Fortify's own lookup.
            $user = User::query()->where('email', Str::lower($email))->first();
            // Always one hash check, also for an unknown address, so the response time does not reveal which
            // addresses have an account (Fortify's own attempt() has a Timebox for this; this callback replaces it).
            $valid = Hash::check($password, $user === null ? DummyHash::value() : $user->password);
            if ($user === null || ! $valid || $user->blocked_at !== null) {
                self::countGuess(Str::lower($email), $user);

                return null;
            }
            // "Ingelogd blijven" (ADR 0030) only once 2FA is confirmed: the remember cookie skips the 2FA step later, so
            // without confirmed 2FA it would stand for a sign-in with the password alone.
            if ($user->two_factor_confirmed_at === null) {
                $request->merge(['remember' => false]);
            } else {
                EndStaleSignIn::remember($request, $user);
            }

            return $user;
        });

        // ASVS 2.2.1: slow down guessing. Per account+network, and per network over all accounts (IPv6: ClientNetwork).
        RateLimiter::for('login', function (Request $request): array {
            $username = $request->input(Fortify::username());
            $email = Str::lower(is_string($username) ? $username : '');

            return [
                Limit::perMinute(5)->by($email.'|'.ClientNetwork::of($request))->response(self::lockout('login')),
                Limit::perMinute(20)->by('ip:'.ClientNetwork::of($request))->response(self::lockout('login')),
            ];
        });

        // All Fortify routes (confirm-password, password change, 2FA management, logout): per user, else per IP.
        RateLimiter::for('fortify', function (Request $request): Limit {
            // Sign-in and the 2FA challenge have their own limiters (login, two-factor).
            if ($request->routeIs('login.store', 'two-factor.login.store')) {
                return Limit::none();
            }

            $userId = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(10)
                ->by(is_string($userId) ? 'user:'.$userId : 'ip:'.ClientNetwork::of($request))
                ->response(self::lockout('fortify'));
        });

        // Fortify 1.45 throttles confirm-password itself; the 'fortify' limiter above is the one we want, so no second counter.
        RateLimiter::for('confirm-password', fn (): Limit => Limit::none());

        // Per account, whatever the address: 5 codes a minute and 20 an hour. Who gets here knows the password already, so
        // reaching the hour limit also mails the account.
        RateLimiter::for('two-factor', function (Request $request): array {
            $loginId = $request->session()->get('login.id');
            $key = EndStaleSignIn::limitKey($request) ?? 'ip:'.ClientNetwork::of($request);

            return [
                Limit::perHour(20)->by('hour:'.$key)->response(self::lockout('two-factor', static fn () => self::mailCodesBlocked($loginId))),
                Limit::perMinute(5)->by($key)->response(self::lockout('two-factor')),
            ];
        });

        // The invited person is not signed in yet.
        RateLimiter::for('invitation-accept', static fn (Request $request): Limit => Limit::perMinute(10)->by('invitation-accept:'.ClientNetwork::of($request)));

        Event::subscribe(RecordAuthEvents::class);
        Event::subscribe(NotifyOwnerOfSecurityChanges::class);
    }

    /**
     * Throttle middleware does not dispatch Lockout, so the 429 response itself writes the audit entry.
     *
     * @param  (\Closure(): void)|null  $also  what else happens on a refusal
     * @return \Closure(Request, array<string, string>): JsonResponse
     */
    private static function lockout(string $scope, ?\Closure $also = null): \Closure
    {
        return static function (Request $request, array $headers) use ($scope, $also): JsonResponse {
            $also?->__invoke();
            // One entry per scope+network per minute, so a flood of blocked requests cannot flood the audit log.
            if (Cache::add('audit:lockout:'.$scope.':'.ClientNetwork::of($request), true, 60)) {
                app(AuditLog::class)->record('auth.lockout', null, ['scope' => $scope]);
            }
            $retryAfter = $headers['Retry-After'] ?? null;

            return new JsonResponse(
                ['message' => __($scope === 'login' ? 'auth.throttle' : 'auth.too_many_attempts', ['seconds' => is_scalar($retryAfter) ? (string) $retryAfter : '60'])],
                429,
                $headers,
            );
        };
    }

    /**
     * Counts wrong passwords per address whatever network they come from, because the limits above stop one network only.
     * It never blocks, or anybody could lock somebody else out; the account gets a mail instead, at most once a day.
     */
    private static function countGuess(string $email, ?User $user): void
    {
        // Also for an unknown address: the same work, so the response time says nothing.
        $guesses = RateLimiter::hit('login-guesses:'.hash('sha256', $email), 3600);
        if ($user === null || $user->blocked_at !== null || $guesses < self::GUESSES_BEFORE_MAIL || ! Cache::add('login:guessed:'.$user->id, true, 86400)) {
            return;
        }
        Mail::to($user->email)->queue(new SecurityChangeMail('veel mislukte inlogpogingen; mogelijk probeert iemand je wachtwoord te raden'));
    }

    /** Tells the account, at most once an hour, that signing in with a code is blocked for a while. */
    private static function mailCodesBlocked(mixed $userId): void
    {
        if (! is_string($userId) || ! Cache::add('two-factor:blocked:'.$userId, true, 3600)) {
            return;
        }
        $email = User::query()->whereKey($userId)->value('email');
        if (is_string($email)) {
            Mail::to($email)->queue(new SecurityChangeMail('inloggen een uur geblokkeerd na te veel pogingen met een verificatiecode; mogelijk kent iemand je wachtwoord'));
        }
    }
}
