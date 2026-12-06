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
 * this application. Only /up is exempt (container healthchecks call it directly). Off only when both settings
 * are empty; a half or malformed configuration fails closed, so a typo cannot silently switch the check off.
 * Off in production is logged as an error (at most every 10 minutes), so health check 0006 raises an alarm.
 */
final class RequireCloudflareAccess
{
    public function __construct(
        private readonly AccessJwtVerifier $verifier,
        private readonly AccessCertificates $certificates,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $teamDomain = config()->string('access.team_domain');
        $audience = config()->string('access.aud');
        if ($request->is('up')) {
            return $next($request);
        }
        if ($teamDomain === '' && $audience === '') {
            $this->reportDisabledInProduction();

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
