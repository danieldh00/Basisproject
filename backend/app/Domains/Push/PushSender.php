<?php

namespace App\Domains\Push;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one Web Push message straight to the push service of the browser (ADR 0053), no third-party push provider.
 * The body is encrypted for exactly that subscription, so the push service only relays it.
 */
final class PushSender
{
    public function __construct(
        private readonly WebPushEncryption $encryption,
        private readonly Vapid $vapid,
    ) {}

    /**
     * Push services a subscription may point at. Anything else is refused, so a subscription can never make the server
     * call an arbitrary address. Suffixes of the host name.
     *
     * @var list<string>
     */
    public const array SERVICES = ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    public static function isAllowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port']) && $parts['port'] !== 443) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');
        foreach (self::SERVICES as $service) {
            if ($host === $service || str_ends_with($host, '.'.$service)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Result: true = delivered to the push service, false = the subscription is gone (404/410), null = a temporary
     * problem (try again later).
     *
     * @param  array<string, mixed>  $message
     */
    public function send(PushSubscription $subscription, array $message): ?bool
    {
        $publicKey = Base64Url::decode($subscription->p256dh);
        $authSecret = Base64Url::decode($subscription->auth);
        if ($publicKey === null || $authSecret === null || ! self::isAllowedEndpoint($subscription->endpoint)) {
            return false;
        }
        $parts = (array) parse_url($subscription->endpoint);
        $audience = 'https://'.($parts['host'] ?? '');

        try {
            $body = $this->encryption->encrypt((string) json_encode($message, JSON_UNESCAPED_UNICODE), $publicKey, $authSecret);
            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => $this->vapid->authorization($audience),
                    'Content-Encoding' => 'aes128gcm',
                    'Content-Type' => 'application/octet-stream',
                    'TTL' => '86400',
                    'Urgency' => 'normal',
                ])
                ->withBody($body, 'application/octet-stream')
                ->post($subscription->endpoint);
        } catch (Throwable $error) {
            Log::warning('Push niet verstuurd', ['error' => $error::class]);

            return null;
        }
        if ($response->successful()) {
            return true;
        }

        return in_array($response->status(), [404, 410], true) ? false : null;
    }
}
