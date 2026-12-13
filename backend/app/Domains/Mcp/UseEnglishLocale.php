<?php

namespace App\Domains\Mcp;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Everything /mcp says (errors, validation) is English: Claude relays and writes it, and English costs fewer tokens.
 * The SPA keeps the app locale. Only the request in flight is affected.
 */
final class UseEnglishLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale('en');

        return $next($request);
    }
}
