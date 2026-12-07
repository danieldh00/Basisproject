<?php

namespace App\Domains\Github\App;

use App\Domains\Github\GithubSyncError;
use Illuminate\Support\Facades\Cache;

/**
 * What the GitHub koppeling is waiting for (ADR 0021): the queue converting the manifest code ("creating") or
 * checking the installation ("installing"), and the last error. Kept in the shared cache so the app container can
 * show what the queue did; the screen polls it.
 */
final class GithubAppFlow
{
    private const string KEY = 'github:app-flow';

    public const string CREATING = 'creating';

    public const string INSTALLING = 'installing';

    public static function start(string $pending): void
    {
        Cache::put(self::KEY, ['pending' => $pending, 'error' => null], now()->addMinutes(15));
    }

    public static function fail(GithubSyncError $error): void
    {
        Cache::put(self::KEY, ['pending' => null, 'error' => $error->value], now()->addDay());
    }

    public static function done(): void
    {
        Cache::forget(self::KEY);
    }

    /**
     * @return array{pending: string|null, error: string|null}
     */
    public static function current(): array
    {
        $state = Cache::get(self::KEY);
        $pending = is_array($state) && is_string($state['pending'] ?? null) ? $state['pending'] : null;
        $error = is_array($state) && is_string($state['error'] ?? null) ? $state['error'] : null;

        return ['pending' => $pending, 'error' => $error];
    }
}
