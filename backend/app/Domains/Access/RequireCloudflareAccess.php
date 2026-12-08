<?php

namespace App\Domains\Access;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defense in depth behind Cloudflare Access (ADR 0013): every request must carry a valid Access JWT for
 * this application. Exempt: /up (container healthchecks call it directly) and the machine endpoints of the MCP
 * connector that claude.ai's servers call without a browser (ADR 0019); those carry their own OAuth and rate limits. Off only when both settings
 * are empty; a half or malformed configuration fails closed, so a typo cannot silently switch the check off.
 * Off in production is logged as an error (at most every 10 minutes), so health check 0006 raises an alarm.
 * The owner can also switch the check off in the app (ADR 0027, AccessSwitch), for when Access is removed in front of
 * the app; then only the app's own sign-in with 2FA guards it. That deliberate choice is not an error.
 */
final class RequireCloudflareAccess
{
    /**
     * Paths reachable without an Access JWT. Keep in sync with the Access bypass application (ops/README.md).
     * /oauth/authorize is deliberately absent: the owner's browser goes through Access, login and 2FA there.
     */
    public const array EXEMPT = [
        'up',
        'mcp',
        'oauth/token',
        'oauth/register',
        '.well-known/oauth-protected-resource',
        '.well-known/oauth-protected-resource/*',
        '.well-known/oauth-authorization-server',
        '.well-known/oauth-authorization-server/*',
    ];

    public function __construct(
        private readonly AccessJwtVerifier $verifier,
        private readonly AccessCertificates $certificates,
        private readonly AccessSwitch $switch,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $teamDomain = config()->string('access.team_domain');
        $audience = config()->string('access.aud');
        if ($request->is(...self::EXEMPT)) {
            return $next($request);
        }
        if ($teamDomain === '' && $audience === '') {
            $this->reportDisabledInProduction();

            return $next($request);
        }

        if (! $this->switch->enabled()) {
            return $next($request);
        }

        $valid = AccessConfig::valid($teamDomain, $audience);
        $jwt = (string) $request->header('Cf-Access-Jwt-Assertion', '');
        if ($valid && $jwt === '') {
            // No token at all: deny before touching the key cache.
            return $this->denied();
        }

        $certs = $valid ? $this->certificates->cached() : [];
        if ($certs === []) {
            // Fail closed: invalid configuration, or the scheduler has not fetched the keys yet (normally within a minute).
            return new JsonResponse(['message' => __('access.unavailable'), 'code' => 'access_unavailable'], 503, ['Retry-After' => '60']);
        }

        if (! $this->verifier->verify($jwt, $certs, $teamDomain, $audience, time())) {
            return $this->denied();
        }

        return $next($request);
    }

    /**
     * Whether this request came through Access with a valid JWT for this app. Used before switching the check back
     * on: if Access is no longer in front of the app, turning the check on would lock everyone out.
     */
    public function hasValidJwt(Request $request): bool
    {
        $teamDomain = config()->string('access.team_domain');
        $audience = config()->string('access.aud');
        $jwt = (string) $request->header('Cf-Access-Jwt-Assertion', '');
        if (! AccessConfig::valid($teamDomain, $audience) || $jwt === '') {
            return false;
        }
        $certs = $this->certificates->cached();

        return $certs !== [] && $this->verifier->verify($jwt, $certs, $teamDomain, $audience, time());
    }

    private function denied(): JsonResponse
    {
        return new JsonResponse(['message' => __('access.denied'), 'code' => 'access_denied'], 403);
    }

    private function reportDisabledInProduction(): void
    {
        if (app()->isProduction() && Cache::add('access:disabled-reported', true, 600)) {
            Log::error('Cloudflare Access-controle staat uit: CF_ACCESS_TEAM_DOMAIN en CF_ACCESS_AUD zijn leeg (zie GO-LIVE.md)');
        }
    }
}
