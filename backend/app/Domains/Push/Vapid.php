<?php

namespace App\Domains\Push;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * The server's VAPID key pair (RFC 8292), created by the app itself the first time it is needed, so nobody has to run a
 * command (ADR 0053). The private key is stored encrypted with APP_KEY in app_settings; the public key is what the
 * browser subscribes against. Changing the key invalidates every subscription (the browsers must subscribe again).
 */
final class Vapid
{
    private const string KEY = 'vapid';

    /** @var array{private: OpenSSLAsymmetricKey, public: string}|null */
    private ?array $pair = null;

    /** The public key, base64url, for `PushManager.subscribe({ applicationServerKey })`. */
    public function publicKey(): string
    {
        return $this->pair()['public'];
    }

    /** The `Authorization` header value for a push service at origin `$audience` (RFC 8292, scheme `vapid`). */
    public function authorization(string $audience): string
    {
        $pair = $this->pair();
        $header = Base64Url::encode((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = Base64Url::encode((string) json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => $this->subject()]));
        $input = $header.'.'.$claims;
        $der = '';
        if (! openssl_sign($input, $der, $pair['private'], OPENSSL_ALGO_SHA256) || ! is_string($der)) {
            throw new RuntimeException('Could not sign the VAPID token');
        }

        return 'vapid t='.$input.'.'.Base64Url::encode(self::rawSignature($der)).', k='.$pair['public'];
    }

    /** Contact for the push service (RFC 8292): the app's own address. */
    private function subject(): string
    {
        $url = rtrim(config()->string('app.url'), '/');

        return str_starts_with($url, 'https://') ? $url : 'mailto:beheer@example.invalid';
    }

    /**
     * @return array{private: OpenSSLAsymmetricKey, public: string}
     */
    private function pair(): array
    {
        if ($this->pair !== null) {
            return $this->pair;
        }
        $stored = $this->read();
        if ($stored === null) {
            $key = WebPushEncryption::newKey();
            $pem = '';
            if (! openssl_pkey_export($key, $pem) || ! is_string($pem)) {
                throw new RuntimeException('Could not export the VAPID key');
            }
            // Two requests creating it at once: the first insert wins, the loser reads that one back.
            DB::table('app_settings')->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'key' => self::KEY,
                'value' => json_encode(['private' => Crypt::encryptString($pem), 'public' => Base64Url::encode(WebPushEncryption::publicPoint($key))]),
                'updated_at' => now(),
            ]);
            $stored = $this->read() ?? throw new RuntimeException('Could not store the VAPID key');
        }

        return $this->pair = $stored;
    }

    /**
     * @return array{private: OpenSSLAsymmetricKey, public: string}|null
     */
    private function read(): ?array
    {
        $raw = DB::table('app_settings')->where('key', self::KEY)->value('value');
        $value = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($value) || ! is_string($value['private'] ?? null) || ! is_string($value['public'] ?? null)) {
            return null;
        }
        $key = openssl_pkey_get_private(Crypt::decryptString($value['private']));

        return $key === false ? null : ['private' => $key, 'public' => $value['public']];
    }

    /** ECDSA signatures come out of openssl as DER; JWT wants the two 32-byte numbers side by side. */
    private static function rawSignature(string $der): string
    {
        $offset = 2;
        if (ord($der[1]) > 0x80) {
            $offset += ord($der[1]) - 0x80;
        }
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $number = substr($der, $offset + 2, $length);
            $parts[] = str_pad(ltrim($number, "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $parts[0].$parts[1];
    }
}
