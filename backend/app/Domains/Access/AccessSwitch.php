<?php

namespace App\Domains\Access;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The owner's switch for the Cloudflare Access check (ADR 0027), stored in app_settings so it can be changed in the
 * app instead of on the server. Default and on any doubt (no row, unreadable value, database error): on. The middleware
 * runs on every request, so the value is cached for 30 seconds; a change clears the cache. With a cache per container,
 * another container sees a change at most 30 seconds later.
 */
final class AccessSwitch
{
    private const string KEY = 'cloudflare_access';

    private const string CACHE_KEY = 'access:switch';

    public function enabled(): bool
    {
        try {
            $value = Cache::remember(self::CACHE_KEY, 30, fn (): bool => $this->read());
        } catch (Throwable $error) {
            // Fail closed: when the setting cannot be read, the check stays on.
            Log::warning('Access-schakelaar niet leesbaar, controle blijft aan', ['error' => $error::class]);

            return true;
        }

        return $value !== false;
    }

    /**
     * @return array{enabled: bool, updated_at: CarbonImmutable|null}
     */
    public function state(): array
    {
        $row = DB::table('app_settings')->select(['value', 'updated_at'])->where('key', self::KEY)->first();
        $updatedAt = $row !== null && is_string($row->updated_at) ? CarbonImmutable::parse($row->updated_at) : null;

        return ['enabled' => $this->enabled(), 'updated_at' => $updatedAt];
    }

    /**
     * Stores the switch. Call inside the transaction that also writes the audit line; clearing the cache afterwards
     * is best effort (forget()), so a cache outage never leaves the log and the stored value apart.
     */
    public function set(bool $enabled, string $userId): void
    {
        DB::table('app_settings')->upsert(
            [['id' => (string) Str::uuid7(), 'key' => self::KEY, 'value' => json_encode(['enabled' => $enabled]), 'updated_by' => $userId, 'updated_at' => now()]],
            ['key'],
            ['value', 'updated_by', 'updated_at'],
        );
    }

    /** Clears the cached value; logs instead of failing, the cache expires within 30 seconds anyway. */
    public function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $error) {
            Log::warning('Cache van de Access-schakelaar niet gewist', ['error' => $error::class]);
        }
    }

    private function read(): bool
    {
        $raw = DB::table('app_settings')->where('key', self::KEY)->value('value');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return ! (is_array($decoded) && ($decoded['enabled'] ?? null) === false);
    }
}
