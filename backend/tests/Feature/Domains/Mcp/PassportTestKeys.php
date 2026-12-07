<?php

namespace Tests\Feature\Domains\Mcp;

/**
 * A fresh RSA key pair for Passport per test (production reads it from the oauth_private_key secret).
 */
trait PassportTestKeys
{
    protected function setUpPassportKeys(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $private);
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);
        config(['passport.private_key' => $private, 'passport.public_key' => $details['key']]);
    }
}
