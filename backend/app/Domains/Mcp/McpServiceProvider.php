<?php

namespace App\Domains\Mcp;

use App\Models\User;
use App\Support\ClientNetwork;
use Carbon\CarbonInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Events\AccessTokenCreated;
use Laravel\Passport\Passport;

/**
 * Wires Laravel Passport and Laravel MCP for the connector (P5, ADR 0019): short-lived tokens, one scope,
 * the consent screen in the SPA, and rate limits for the machine endpoints that sit outside Cloudflare Access.
 */
final class McpServiceProvider extends ServiceProvider
{
    /** Access tokens are short; claude.ai refreshes them with the refresh token. */
    public const int ACCESS_TOKEN_MINUTES = 60;

    /** A refresh token unused this long ends the connection; connecting again needs login + 2FA. */
    public const int REFRESH_TOKEN_DAYS = 30;

    /** New clients per day for everybody together. */
    public const int REGISTRATIONS_PER_DAY = 1000;

    public function register(): void
    {
        // Our own routes with our own middleware (routes/root.php); Passport's defaults would skip the 2FA check.
        Passport::ignoreRoutes();
    }

    public function boot(): void
    {
        Passport::tokensCan([Registrar::OAUTH_SCOPE => 'Projecten, taken en ideeën lezen en bijwerken']);
        Passport::defaultScopes([Registrar::OAUTH_SCOPE]);
        Passport::tokensExpireIn(CarbonInterval::minutes(self::ACCESS_TOKEN_MINUTES));
        Passport::refreshTokensExpireIn(CarbonInterval::days(self::REFRESH_TOKEN_DAYS));
        // Passport hands over the request; the SPA shows the consent screen and reads it via GET /api/oauth/pending.
        Passport::authorizationView(PendingAuthorization::handOver(...));

        // Any change to 2FA (off, new secret, confirmed) ends the connector grants, like a password change does:
        // a re-enabled 2FA must not bring old tokens back to life.
        Event::listen(
            [TwoFactorAuthenticationDisabled::class, TwoFactorAuthenticationEnabled::class, TwoFactorAuthenticationConfirmed::class],
            static function (object $event): void {
                $user = property_exists($event, 'user') ? $event->user : null;
                if ($user instanceof User) {
                    app(OAuthGrants::class)->revokeAll($user->id);
                }
            },
        );

        // Every token (at connecting and at each refresh) marks the client as used, so the clean-up keeps it for a while.
        Event::listen(AccessTokenCreated::class, static function (AccessTokenCreated $event): void {
            DB::table('oauth_clients')->where('id', $event->clientId)->update(['last_token_at' => now()]);
        });

        // Per signed-in owner; the tools do small reads and writes, so this is generous for a chat and tight for abuse.
        RateLimiter::for('mcp', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(60)->by('mcp:'.($user instanceof User ? $user->id : ClientNetwork::of($request)));
        });
        // Anyone on the internet can reach these two, so per network and tight. The limit for everybody together only guards the
        // table (unused registrations are removed after a day) and is wide, so a few strangers cannot use up the day.
        RateLimiter::for('oauth-register', fn (Request $request): array => [
            Limit::perHour(10)->by('oauth-register:'.ClientNetwork::of($request)),
            Limit::perDay(self::REGISTRATIONS_PER_DAY)->by('oauth-register')->response(static function (Request $request, array $headers): JsonResponse {
                if (Cache::add('oauth-register:full', true, 3600)) {
                    Log::warning('Registratie van nieuwe AI-koppelingen: daglimiet bereikt');
                }

                return new JsonResponse(['message' => __('auth.too_many_attempts', ['seconds' => is_scalar($headers['Retry-After'] ?? null) ? (string) $headers['Retry-After'] : '3600'])], 429, $headers);
            }),
        ]);
        RateLimiter::for('oauth-token', fn (Request $request): Limit => Limit::perMinute(20)->by('oauth-token:'.ClientNetwork::of($request)));
    }
}
