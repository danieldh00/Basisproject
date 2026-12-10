<?php

namespace App\Domains\Microsoft\Setup;

use App\Domains\Microsoft\MicrosoftSetupFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Signing in as the admin with a code (OAuth device code flow, ADR 0045): the dashboard asks Microsoft for a code, the
 * owner types it on microsoft.com/devicelogin and signs in, the queue polls until Microsoft hands over a token.
 * Two public Microsoft clients are used, one per job: the Graph command line tools (create the Entra app) and the
 * Exchange Online PowerShell client (create the mailbox and scope the app). Both are what an admin would use by hand.
 */
final class DeviceLogin
{
    public const string GRAPH_CLIENT = '14d82eec-204b-4c2f-b7e8-296a70dab67e';

    public const string EXCHANGE_CLIENT = 'fb78d390-0c51-40cd-8e17-fdbfab77341b';

    public const string GRAPH_SCOPE = 'https://graph.microsoft.com/Application.ReadWrite.All https://graph.microsoft.com/Organization.Read.All https://graph.microsoft.com/User.Read';

    public const string EXCHANGE_SCOPE = 'https://outlook.office365.com/.default';

    private const string BASE = 'https://login.microsoftonline.com/organizations/oauth2/v2.0';

    /**
     * @return array{device_code: string, user_code: string, verification_uri: string, interval: int, expires_at: int}
     */
    public function start(string $client, string $scope): array
    {
        try {
            $response = Http::asForm()->timeout(15)->post(self::BASE.'/devicecode', ['client_id' => $client, 'scope' => $scope]);
        } catch (ConnectionException) {
            throw new MicrosoftSetupFailed('unreachable');
        }
        $deviceCode = $response->json('device_code');
        $userCode = $response->json('user_code');
        if (! $response->successful() || ! is_string($deviceCode) || ! is_string($userCode)) {
            throw new MicrosoftSetupFailed('login_failed', self::errorOf($response->json()));
        }
        $uri = $response->json('verification_uri');
        $expiresIn = $response->json('expires_in');
        $interval = $response->json('interval');

        return [
            'device_code' => $deviceCode,
            'user_code' => $userCode,
            'verification_uri' => is_string($uri) && str_starts_with($uri, 'https://') ? $uri : 'https://microsoft.com/devicelogin',
            'interval' => max(5, is_numeric($interval) ? (int) $interval : 5),
            'expires_at' => time() + min(900, is_numeric($expiresIn) ? (int) $expiresIn : 900),
        ];
    }

    /**
     * One poll. `pending`: not signed in yet; `slow_down`: poll less often; `ok`: the token is in `token`.
     * A declined or expired sign-in is an exception.
     *
     * @return array{status: 'pending'|'slow_down'|'ok', token: string|null}
     */
    public function poll(string $client, #[\SensitiveParameter] string $deviceCode): array
    {
        try {
            $response = Http::asForm()->timeout(15)->post(self::BASE.'/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
                'client_id' => $client,
                'device_code' => $deviceCode,
            ]);
        } catch (ConnectionException) {
            // A hiccup while the owner is signing in: try again at the next poll.
            return ['status' => 'pending', 'token' => null];
        }
        $token = $response->json('access_token');
        if ($response->successful() && is_string($token) && $token !== '') {
            return ['status' => 'ok', 'token' => $token];
        }
        $error = $response->json('error');
        if ($error === 'authorization_pending') {
            return ['status' => 'pending', 'token' => null];
        }
        if ($error === 'slow_down') {
            return ['status' => 'slow_down', 'token' => null];
        }
        throw new MicrosoftSetupFailed($error === 'authorization_declined' || $error === 'access_denied' ? 'login_declined' : ($error === 'expired_token' ? 'login_expired' : 'login_failed'), self::errorOf($response->json()));
    }

    /**
     * Microsoft's error code and the first line of its description, cut short; never request data.
     */
    public static function errorOf(mixed $body): ?string
    {
        if (! is_array($body)) {
            return null;
        }
        $error = $body['error'] ?? null;
        $code = is_array($error) ? ($error['code'] ?? null) : $error;
        $message = is_array($error) ? ($error['message'] ?? null) : ($body['error_description'] ?? null);
        $text = trim((is_string($code) ? $code : '').' '.(is_string($message) ? strtok($message, "\r\n") : ''));

        return $text === '' ? null : mb_substr($text, 0, 300);
    }
}
