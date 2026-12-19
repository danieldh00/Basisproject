<?php

namespace Tests\Unit\Domains\Push;

use App\Domains\Push\Base64Url;
use App\Domains\Push\WebPushEncryption;
use InvalidArgumentException;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\TestCase;

/**
 * Message encryption for Web Push (ADR 0053), proven against the example of RFC 8291 section 5.
 */
final class WebPushEncryptionTest extends TestCase
{
    private const string USER_PUBLIC = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';

    private const string AUTH = 'BTBZMqHH6r4Tts7J_aSIgg';

    private const string SENDER_PRIVATE = 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw';

    private const string SENDER_PUBLIC = 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8';

    private const string SALT = 'DGv6ra1nlYgDCS1FRnbzlw';

    private const string EXPECTED = 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN';

    private function senderKey(): OpenSSLAsymmetricKey
    {
        $der = hex2bin('30770201010420').Base64Url::decode(self::SENDER_PRIVATE).hex2bin('a00a06082a8648ce3d030107a144034200').Base64Url::decode(self::SENDER_PUBLIC);
        $key = openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n");
        $this->assertNotFalse($key);

        return $key;
    }

    public function test_matches_the_rfc_8291_example(): void
    {
        $body = (new WebPushEncryption)->encrypt(
            'When I grow up, I want to be a watermelon',
            (string) Base64Url::decode(self::USER_PUBLIC),
            (string) Base64Url::decode(self::AUTH),
            Base64Url::decode(self::SALT),
            $this->senderKey(),
        );

        $this->assertSame(self::EXPECTED, Base64Url::encode($body));
    }

    public function test_every_message_gets_its_own_salt_and_sender_key(): void
    {
        $encryption = new WebPushEncryption;
        $public = (string) Base64Url::decode(self::USER_PUBLIC);
        $auth = (string) Base64Url::decode(self::AUTH);

        $this->assertNotSame($encryption->encrypt('x', $public, $auth), $encryption->encrypt('x', $public, $auth));
    }

    public function test_refuses_bad_keys_and_too_large_payloads(): void
    {
        $encryption = new WebPushEncryption;
        $auth = (string) Base64Url::decode(self::AUTH);

        $this->expectException(InvalidArgumentException::class);
        $encryption->encrypt('x', 'short', $auth);
    }

    public function test_refuses_a_payload_that_does_not_fit_one_record(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new WebPushEncryption)->encrypt(str_repeat('a', WebPushEncryption::MAX_PAYLOAD + 1), (string) Base64Url::decode(self::USER_PUBLIC), (string) Base64Url::decode(self::AUTH));
    }

    public function test_base64url_roundtrip_and_rejection(): void
    {
        $this->assertSame("\xfb\xff", Base64Url::decode(Base64Url::encode("\xfb\xff")));
        $this->assertNull(Base64Url::decode('not valid!'));
        $this->assertNull(Base64Url::decode(''));
    }
}
