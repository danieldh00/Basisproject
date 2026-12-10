<?php

namespace App\Domains\Microsoft\Http;

use App\Domains\Microsoft\InboundMail;
use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Microsoft\MicrosoftFlow;

/**
 * What the Microsoft 365 screen shows (ADR 0045): the connection (never the secret), what the setup is busy with and
 * how many mails came in the last seven days. Read by the app container, written by the queue and the scheduler.
 */
final class MicrosoftStatus
{
    /**
     * @return array<string, mixed>
     */
    public static function current(): array
    {
        $connection = MicrosoftConnection::query()->select(MicrosoftConnection::STATUS_COLUMNS)->first();
        $since = now()->subDays(7);

        return [
            'connection' => $connection === null ? null : [
                'mailbox' => $connection->mailbox,
                'stage' => $connection->stage,
                'error' => $connection->error,
                'error_detail' => $connection->error_detail,
                'secret_expires_at' => $connection->secret_expires_at?->utc()->toIso8601ZuluString(),
                'verified_at' => $connection->verified_at?->utc()->toIso8601ZuluString(),
                'last_polled_at' => $connection->last_polled_at?->utc()->toIso8601ZuluString(),
                'app_url' => 'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationMenuBlade/~/Overview/appId/'.rawurlencode($connection->client_id),
            ],
            'flow' => MicrosoftFlow::current(),
            'inbound' => [
                'accepted' => InboundMail::query()->where('result', 'accepted')->where('created_at', '>=', $since)->count(),
                'ignored' => InboundMail::query()->where('result', '!=', 'accepted')->where('created_at', '>=', $since)->count(),
            ],
        ];
    }
}
