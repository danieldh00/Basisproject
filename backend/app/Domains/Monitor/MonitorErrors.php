<?php

namespace App\Domains\Monitor;

/**
 * The short error codes of a check (ADR 0071) in words: English for tickets (builders read them over MCP), Dutch for
 * mails and the screens (the SPA has the same list in api/monitors.ts).
 */
final class MonitorErrors
{
    private const array ENGLISH = [
        'unreachable' => 'The application did not answer (connection refused or no route).',
        'timeout' => 'The application did not answer within 10 seconds.',
        'tls_error' => 'The TLS connection failed (certificate expired or not trusted).',
        'unexpected_status' => 'The application answered with an unexpected HTTP status.',
        'unauthorized' => 'The health API refused the token (401).',
        'forbidden' => 'The health API or its firewall refused the token (403).',
        'not_found' => 'The health endpoint does not exist (404).',
        'rate_limited' => 'The health API asked the monitor to slow down (429).',
        'invalid_response' => 'The answer did not follow the health contract.',
        'unsupported_contract' => 'The health API uses a contract version this monitor does not know.',
        'reported_down' => 'The application reports itself as down.',
        'blocked_url' => 'The address is not allowed (loopback or link-local).',
        'no_secret' => 'No token is set for this health API.',
    ];

    private const array DUTCH = [
        'unreachable' => 'De applicatie antwoordde niet (verbinding geweigerd of geen route).',
        'timeout' => 'De applicatie antwoordde niet binnen 10 seconden.',
        'tls_error' => 'De TLS-verbinding mislukte (certificaat verlopen of niet vertrouwd).',
        'unexpected_status' => 'De applicatie gaf een onverwachte HTTP-status.',
        'unauthorized' => 'De health-API weigert het token (401).',
        'forbidden' => 'De health-API of de firewall ervoor weigert het token (403).',
        'not_found' => 'Het health-adres bestaat niet (404).',
        'rate_limited' => 'De health-API vraagt om rustiger aan te doen (429).',
        'invalid_response' => 'Het antwoord volgt het health-contract niet.',
        'unsupported_contract' => 'De health-API gebruikt een contractversie die de monitor niet kent.',
        'reported_down' => 'De applicatie meldt zelf dat ze niet werkt.',
        'blocked_url' => 'Dit adres is niet toegestaan (loopback of link-local).',
        'no_secret' => 'Er is nog geen token ingesteld voor deze health-API.',
    ];

    public static function english(?string $code): string
    {
        return self::ENGLISH[$code ?? ''] ?? 'Unknown error.';
    }

    public static function dutch(?string $code): string
    {
        return self::DUTCH[$code ?? ''] ?? 'Onbekende fout.';
    }
}
