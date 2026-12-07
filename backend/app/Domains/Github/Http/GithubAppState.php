<?php

namespace App\Domains\Github\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * One-time state values for the two redirects from GitHub (ADR 0021), kept in the session of the owner who started
 * them. A redirect is only accepted with the matching value, so nobody can push a code or installation id of their
 * own into the dashboard (CSRF on the OAuth-style flow).
 */
final class GithubAppState
{
    public const string MANIFEST = 'github_app.manifest_state';

    public const string INSTALL = 'github_app.install_state';

    public static function issue(Request $request, string $key): string
    {
        $state = Str::random(40);
        $request->session()->put($key, $state);

        return $state;
    }

    /**
     * @throws ValidationException when the value is missing, used or different
     */
    public static function consume(Request $request, string $key, string $given): void
    {
        $expected = $request->session()->pull($key);
        if (! is_string($expected) || ! hash_equals($expected, $given)) {
            throw ValidationException::withMessages(['state' => __('github.state_mismatch')]);
        }
    }
}
