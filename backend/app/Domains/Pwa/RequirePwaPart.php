<?php

namespace App\Domains\Pwa;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side enforcement for the mobile app (ADR 0053). The PWA names the part it is calling for in `X-Pwa-Part`;
 * when that part is switched off or not linked to the user's role the request is refused, whichever endpoint it is.
 * The desktop app sends no header and is not affected. Data rights (project membership) stay with the endpoints.
 */
final class RequirePwaPart
{
    public function __construct(private readonly PwaSettings $settings) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->header('X-Pwa-Part');
        $user = $request->user();
        if ($header === null || ! $user instanceof User) {
            return $next($request);
        }

        $part = is_string($header) ? PwaPart::tryFrom($header) : null;
        if ($part === null || ! $this->settings->allows($user, $part)) {
            return new JsonResponse(['message' => __('pwa.part_off'), 'code' => 'pwa_part_off'], 403);
        }

        return $next($request);
    }
}
