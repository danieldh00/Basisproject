<?php

namespace App\Domains\Access;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defense in depth behind Cloudflare Access (ADR 0013): every request must carry a valid Access JWT for
 * this application. Only /up is exempt (container healthchecks call it directly). Off only when both settings
 * are empty; a half or malformed configuration fails closed, so a typo cannot silently switch the check off.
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
        if (($teamDomain === '' && $audience === '') || $request->is('up')) {
            return $next($request);
        }

        $certs = AccessConfig::valid($teamDomain, $audience) ? $this->certificates->cached() : [];
        if ($certs === []) {
            // Fail closed: the scheduler has not fetched the keys yet (normally within a minute after start).
            return new JsonResponse(['message' => __('access.unavailable'), 'code' => 'access_unavailable'], 503, ['Retry-After' => '60']);
        }

        $jwt = (string) $request->header('Cf-Access-Jwt-Assertion', '');
        if ($jwt === '' || ! $this->verifier->verify($jwt, $certs, $teamDomain, $audience, time())) {
            return new JsonResponse(['message' => __('access.denied'), 'code' => 'access_denied'], 403);
        }

        return $next($request);
    }
}
