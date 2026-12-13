<?php

/*
 * Routes outside /api for the MCP connector (P5, ADR 0019), loaded by bootstrap/app.php without a middleware group.
 * Machine endpoints (claude.ai's servers, no browser): /mcp, /oauth/token, /oauth/register and the /.well-known
 * metadata. These bypass Cloudflare Access and carry their own authentication and rate limits.
 * Browser endpoints (the owner): /oauth/authorize stays behind Access, the SPA session and 2FA.
 */

use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Domains\Mcp\BuilderTokens\AuthenticateBuilderToken;
use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\RedirectToSpaSignIn;
use App\Domains\Mcp\UseEnglishLocale;
use App\Domains\Team\RestrictMembers;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;
use Laravel\Passport\Http\Middleware\CheckToken;

Mcp::web('/mcp', DashboardServer::class)->name('mcp')->middleware([
    // A builder token (ADR 0034) signs in its builder on the api guard first; any other bearer goes to Passport.
    UseEnglishLocale::class,
    AuthenticateBuilderToken::class,
    'auth:api',
    CheckToken::using(Registrar::OAUTH_SCOPE),
    // Members and builders pass (route name `mcp`); each tool decides by role and filters per project (ADR 0028).
    RestrictMembers::class,
    RequireConfirmedTwoFactor::class,
    'throttle:mcp',
]);

// RFC 9728 / RFC 8414 metadata. Registration is our own route below, so it gets a rate limit.
Mcp::oauthRoutes('oauth', registration: false);
Route::post('oauth/register', OAuthRegisterController::class)
    ->middleware('throttle:oauth-register')
    ->name('mcp.oauth.register');

Route::post('oauth/token', [AccessTokenController::class, 'issueToken'])
    ->middleware('throttle:oauth-token')
    ->name('passport.token');

Route::get('oauth/authorize', [AuthorizationController::class, 'authorize'])
    ->middleware(['web', RedirectToSpaSignIn::class, RestrictMembers::class, 'throttle:30,1,oauth-authorize'])
    ->name('passport.authorizations.authorize');

Route::middleware(['web', 'auth:web', RestrictMembers::class, RequireConfirmedTwoFactor::class, 'throttle:30,1,oauth-authorize'])->group(function (): void {
    Route::post('oauth/authorize', [ApproveAuthorizationController::class, 'approve'])->name('passport.authorizations.approve');
    Route::delete('oauth/authorize', [DenyAuthorizationController::class, 'deny'])->name('passport.authorizations.deny');
});
