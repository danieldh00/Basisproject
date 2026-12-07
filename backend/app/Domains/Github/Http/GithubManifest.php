<?php

namespace App\Domains\Github\Http;

use App\Domains\Github\GithubPermissions;
use Illuminate\Support\Str;

/**
 * The manifest from which GitHub creates the app (ADR 0021): private, read-only (GithubPermissions: issues, contents, pull requests, actions, metadata), no webhook,
 * back to the dashboard after creating and after installing. Built from APP_URL; no host name in the code.
 */
final class GithubManifest
{
    /**
     * @return array<string, mixed>
     */
    public static function make(): array
    {
        $base = rtrim(config()->string('app.url'), '/');

        return [
            // App names are unique on all of GitHub; the suffix avoids a clash. The owner can rename it in GitHub's form.
            'name' => 'Dashboard '.Str::lower(Str::random(6)),
            'url' => $base,
            'redirect_url' => $base.'/instellingen/koppelingen/github/aangemaakt',
            'setup_url' => $base.'/instellingen/koppelingen/github/geinstalleerd',
            'setup_on_update' => false,
            'public' => false,
            'default_permissions' => GithubPermissions::manifest(),
            'default_events' => [],
        ];
    }
}
