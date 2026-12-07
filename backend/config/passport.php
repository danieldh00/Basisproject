<?php

/*
 * Laravel Passport: the OAuth 2.1 authorization server behind the MCP connector (P5, ADR 0019).
 * One RSA key pair signs the access tokens. Only the private key is a secret: the entrypoint generates it on first
 * start in the storage volume and sets it as PASSPORT_PRIVATE_KEY; the public key is derived from it, so there is one secret to rotate.
 */

$privateKey = env('PASSPORT_PRIVATE_KEY');
$publicKey = env('PASSPORT_PUBLIC_KEY');

if (is_string($privateKey) && $privateKey !== '' && ! (is_string($publicKey) && $publicKey !== '')) {
    $key = openssl_pkey_get_private($privateKey);
    $details = $key === false ? false : openssl_pkey_get_details($key);
    $publicKey = is_array($details) && is_string($details['key'] ?? null) ? $details['key'] : null;
}

return [

    // The session guard that signs the owner in on the consent screen (the SPA's own session).
    'guard' => 'web',

    // Routes are registered by the Mcp domain (app/Domains/Mcp/routes/root.php), not by Passport.
    'middleware' => [],

    'private_key' => $privateKey,

    'public_key' => $publicKey,

    'connection' => env('PASSPORT_CONNECTION'),

];
