<?php

namespace App\Domains\Push;

use InvalidArgumentException;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Message encryption for Web Push, RFC 8291 with the aes128gcm content coding of RFC 8188, on PHP's openssl only
 * (ADR 0053: no extra dependency). One record per message; a payload is at most MAX_PAYLOAD bytes, which every push
 * service accepts (4096 bytes in all, minus the header).
 */
final class WebPushEncryption
{
    public const int MAX_PAYLOAD = 3993;

    private const int RECORD_SIZE = 4096;

    /** DER prefix of an uncompressed P-256 public key (SubjectPublicKeyInfo), followed by the 65-byte point. */
    private const string SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /**
     * The request body for one subscription.
     *
     * @param  string  $userPublic  the browser's public key (65 bytes, raw)
     * @param  string  $authSecret  the browser's auth secret (16 bytes, raw)
     * @param  string|null  $salt  fixed salt, for tests only
     * @param  OpenSSLAsymmetricKey|null  $ephemeral  fixed sender key, for tests only
     */
    public function encrypt(string $payload, string $userPublic, string $authSecret, ?string $salt = null, ?OpenSSLAsymmetricKey $ephemeral = null): string
    {
        if (strlen($payload) > self::MAX_PAYLOAD) {
            throw new InvalidArgumentException('Push payload too large');
        }
        if (strlen($userPublic) !== 65 || $userPublic[0] !== "\x04" || strlen($authSecret) !== 16) {
            throw new InvalidArgumentException('Invalid subscription keys');
        }
        $salt ??= random_bytes(16);
        $ephemeral ??= self::newKey();
        $senderPublic = self::publicPoint($ephemeral);

        $peer = openssl_pkey_get_public(self::pem((string) hex2bin(self::SPKI_PREFIX).$userPublic));
        if ($peer === false) {
            throw new InvalidArgumentException('Invalid subscription public key');
        }
        $shared = openssl_pkey_derive($peer, $ephemeral, 32);
        if ($shared === false) {
            throw new RuntimeException('Key agreement failed');
        }

        // RFC 8291 section 3.4: mix the shared secret with the auth secret, then derive key and nonce (RFC 8188).
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$userPublic.$senderPublic, $authSecret);
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);

        $tag = '';
        $encrypted = openssl_encrypt($payload."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($encrypted === false) {
            throw new RuntimeException('Encryption failed');
        }

        return $salt.pack('N', self::RECORD_SIZE).pack('C', strlen($senderPublic)).$senderPublic.$encrypted.$tag;
    }

    public static function newKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            throw new RuntimeException('Could not create an EC key');
        }

        return $key;
    }

    /** The 65-byte uncompressed public point of a P-256 key. */
    public static function publicPoint(OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key);
        $x = is_array($details) && is_array($details['ec'] ?? null) ? ($details['ec']['x'] ?? null) : null;
        $y = is_array($details) && is_array($details['ec'] ?? null) ? ($details['ec']['y'] ?? null) : null;
        if (! is_string($x) || ! is_string($y)) {
            throw new RuntimeException('Could not read the EC public key');
        }

        return "\x04".str_pad($x, 32, "\0", STR_PAD_LEFT).str_pad($y, 32, "\0", STR_PAD_LEFT);
    }

    private static function pem(string $der): string
    {
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }
}
