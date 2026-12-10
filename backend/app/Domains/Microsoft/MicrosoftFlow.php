<?php

namespace App\Domains\Microsoft;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Where the Microsoft setup is (ADR 0045): waiting for a sign-in with a code (graph, then exchange), or busy making
 * things. Kept in the shared cache so the app container can show what the queue does; the screen polls it. The device
 * code (what the queue redeems for the admin token) is kept encrypted and never leaves the server.
 */
final class MicrosoftFlow
{
    private const string KEY = 'microsoft:flow';

    public const string GRAPH_LOGIN = 'graph_login';

    public const string GRAPH_BUSY = 'graph_busy';

    public const string EXCHANGE_LOGIN = 'exchange_login';

    public const string EXCHANGE_BUSY = 'exchange_busy';

    public const string VERIFYING = 'verifying';

    /** Time to type the code on the Microsoft page before the code expires anyway. */
    private const int LOGIN_MINUTES = 15;

    /**
     * @param  array{device_code: string, user_code: string, verification_uri: string, interval: int, expires_at: int}|null  $login
     * @param  array{mailbox: string}  $settings
     */
    public static function start(string $step, array $settings, ?array $login = null): void
    {
        Cache::put(self::KEY, [
            'step' => $step,
            'settings' => $settings,
            'user_code' => $login['user_code'] ?? null,
            'verification_uri' => $login['verification_uri'] ?? null,
            'interval' => $login['interval'] ?? null,
            'expires_at' => $login['expires_at'] ?? null,
            'device_code' => $login === null ? null : Crypt::encryptString($login['device_code']),
            'error' => null,
            'detail' => null,
        ], now()->addMinutes(self::LOGIN_MINUTES + 10));
    }

    public static function fail(string $error, ?string $detail = null): void
    {
        $state = Cache::get(self::KEY);
        $settings = is_array($state) && is_array($state['settings'] ?? null) ? $state['settings'] : [];
        Cache::put(self::KEY, [
            'step' => null, 'settings' => $settings, 'user_code' => null, 'verification_uri' => null, 'interval' => null,
            'expires_at' => null, 'device_code' => null, 'error' => $error, 'detail' => $detail === null ? null : mb_substr($detail, 0, 300),
        ], now()->addDay());
    }

    public static function done(): void
    {
        Cache::forget(self::KEY);
    }

    /**
     * The state for the queue: includes the decrypted device code. Null when no sign-in is pending.
     *
     * @return array{step: string, settings: array{mailbox: string}, device_code: string, interval: int, expires_at: int}|null
     */
    public static function pendingLogin(): ?array
    {
        $state = Cache::get(self::KEY);
        if (! is_array($state) || ! is_string($state['device_code'] ?? null) || ! is_string($state['step'] ?? null)
            || ! is_array($state['settings'] ?? null) || ! is_string($state['settings']['mailbox'] ?? null)
            || ! is_int($state['interval'] ?? null) || ! is_int($state['expires_at'] ?? null)) {
            return null;
        }

        return [
            'step' => $state['step'],
            'settings' => ['mailbox' => $state['settings']['mailbox']],
            'device_code' => Crypt::decryptString($state['device_code']),
            'interval' => $state['interval'],
            'expires_at' => $state['expires_at'],
        ];
    }

    /** Moves to a busy step (the login succeeded) and drops the used device code. */
    public static function busy(string $step): void
    {
        $state = Cache::get(self::KEY);
        $mailbox = is_array($state) && is_array($state['settings'] ?? null) && is_string($state['settings']['mailbox'] ?? null) ? $state['settings']['mailbox'] : '';
        self::start($step, ['mailbox' => $mailbox]);
    }

    /**
     * What the screen may see: the step, the code to type, the error. Never the device code.
     *
     * @return array{step: string|null, user_code: string|null, verification_uri: string|null, expires_at: string|null, error: string|null, detail: string|null}
     */
    public static function current(): array
    {
        $state = Cache::get(self::KEY);
        $state = is_array($state) ? $state : [];
        $expires = is_int($state['expires_at'] ?? null) ? $state['expires_at'] : null;

        return [
            'step' => is_string($state['step'] ?? null) ? $state['step'] : null,
            'user_code' => is_string($state['user_code'] ?? null) ? $state['user_code'] : null,
            'verification_uri' => is_string($state['verification_uri'] ?? null) ? $state['verification_uri'] : null,
            'expires_at' => $expires === null ? null : gmdate('Y-m-d\TH:i:s\Z', $expires),
            'error' => is_string($state['error'] ?? null) ? $state['error'] : null,
            'detail' => is_string($state['detail'] ?? null) ? $state['detail'] : null,
        ];
    }
}
