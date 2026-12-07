<?php

namespace App\Domains\Mcp;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /oauth/authorize without a signed-in owner with confirmed 2FA: hand over to the SPA (/koppelen/start), which
 * signs in (password + TOTP) and then opens this URL again. Needed because the session cookie is SameSite=Strict:
 * the first visit comes from claude.ai (cross-site) and carries no cookie; the second one starts on our own site.
 * A same-origin request that still has no session would loop, so that one gets an error instead.
 */
final class RedirectToSpaSignIn
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');
        if ($user instanceof User && $user->two_factor_confirmed_at !== null) {
            return $next($request);
        }

        if ($request->headers->get('Sec-Fetch-Site') === 'same-origin') {
            return new JsonResponse(['message' => __('mcp.authorize_failed'), 'code' => 'authorize_failed'], 401);
        }

        return new RedirectResponse('/koppelen/start?'.http_build_query(['terug' => $request->getRequestUri()]));
    }
}
