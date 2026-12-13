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
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale('en');
        // A key without an English text falls back to the Dutch text, never to the raw key.
        App::setFallbackLocale('nl');

        return $next($request);
    }
}
