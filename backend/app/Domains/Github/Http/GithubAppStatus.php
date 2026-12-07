<?php

namespace App\Domains\Github\Http;

use App\Domains\Github\App\GithubAppFlow;
use App\Domains\Github\GithubApp;

/**
 * The API shape of the GitHub koppeling: the app, its installation and what the queue is busy with. Never secrets.
 */
final class GithubAppStatus
{
    /**
     * @return array<string, mixed>
     */
    public static function current(): array
    {
        $app = GithubApp::query()->select(GithubApp::STATUS_COLUMNS)->first();

        return [
            'app' => $app === null ? null : [
                'name' => $app->name,
                'slug' => $app->slug,
                'owner' => $app->owner_login,
                'html_url' => $app->html_url,
                'settings_url' => $app->settingsUrl(),
                'created_at' => $app->created_at->utc()->toIso8601ZuluString(),
            ],
            'installation' => $app?->installation_id === null ? null : [
                'account' => $app->installation_account,
                'url' => $app->installation_url,
                'installed_at' => $app->installed_at?->utc()->toIso8601ZuluString(),
            ],
            ...GithubAppFlow::current(),
        ];
    }
}
