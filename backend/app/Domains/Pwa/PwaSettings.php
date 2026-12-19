<?php

namespace App\Domains\Pwa;

use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The owner's switches for the mobile app (ADR 0053), kept in app_settings under one key: the module as a whole
 * (default on) and per part on/off plus the roles that may use it. Defaults apply for everything not stored, so a
 * new part works without a migration. Read on every PWA request, so cached for 30 seconds; a change clears it.
 */
final class PwaSettings
{
    private const string KEY = 'pwa';

    private const string CACHE_KEY = 'pwa:settings';

    /** Roles an owner can link to a part. Builders are left out on purpose. */
    public const array ROLES = ['owner', 'member'];

    /**
     * @return array{enabled: bool, parts: array<string, array{enabled: bool, roles: list<string>}>}
     */
    public function all(): array
    {
        try {
            /** @var array{enabled: bool, parts: array<string, array{enabled: bool, roles: list<string>}>} $settings */
            $settings = Cache::remember(self::CACHE_KEY, 30, fn (): array => $this->read());
        } catch (Throwable) {
            // Fail closed: the module is off when the setting cannot be read.
            return ['enabled' => false, 'parts' => $this->defaults()];
        }

        return $settings;
    }

    /** Whether this user may use the part right now: module on, part on, role linked, never for a builder. */
    public function allows(User $user, PwaPart $part): bool
    {
        if ($user->role === UserRole::Builder) {
            return false;
        }
        $settings = $this->all();
        // A recipes account (ADR 0062) has a fixed scope: Recipes and Push, no matter what the roles list says.
        if ($user->role === UserRole::Recipes) {
            return $settings['enabled']
                && in_array($part, [PwaPart::Recipes, PwaPart::Push], true)
                && $settings['parts'][$part->value]['enabled'];
        }

        return $settings['enabled']
            && $settings['parts'][$part->value]['enabled']
            && in_array($user->role->value, $settings['parts'][$part->value]['roles'], true);
    }

    /**
     * The parts this user can see, in a fixed order. Empty when the module is off or the user has none.
     *
     * @return list<string>
     */
    public function visibleParts(User $user): array
    {
        return array_values(array_filter(
            PwaPart::values(),
            fn (string $part): bool => $this->allows($user, PwaPart::from($part)),
        ));
    }

    /**
     * Stores the settings. Call inside the transaction that also writes the audit line.
     *
     * @param  array<string, array{enabled: bool, roles: list<string>}>  $parts
     */
    public function set(bool $enabled, array $parts, string $userId): void
    {
        DB::table('app_settings')->upsert(
            [['id' => (string) Str::uuid7(), 'key' => self::KEY, 'value' => json_encode(['enabled' => $enabled, 'parts' => $parts]), 'updated_by' => $userId, 'updated_at' => now()]],
            ['key'],
            ['value', 'updated_by', 'updated_at'],
        );
    }

    public function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Best effort: the cache expires within 30 seconds anyway.
        }
    }

    /**
     * @return array{enabled: bool, parts: array<string, array{enabled: bool, roles: list<string>}>}
     */
    private function read(): array
    {
        $raw = DB::table('app_settings')->where('key', self::KEY)->value('value');
        $stored = is_string($raw) ? json_decode($raw, true) : null;
        $stored = is_array($stored) ? $stored : [];
        $storedParts = is_array($stored['parts'] ?? null) ? $stored['parts'] : [];

        $parts = $this->defaults();
        foreach ($parts as $name => $default) {
            $row = $storedParts[$name] ?? null;
            if (! is_array($row)) {
                continue;
            }
            $roles = is_array($row['roles'] ?? null)
                ? array_values(array_intersect(self::ROLES, array_filter($row['roles'], 'is_string')))
                : $default['roles'];
            $parts[$name] = ['enabled' => ($row['enabled'] ?? true) !== false, 'roles' => $roles];
        }

        return ['enabled' => ($stored['enabled'] ?? true) !== false, 'parts' => $parts];
    }

    /**
     * @return array<string, array{enabled: bool, roles: list<string>}>
     */
    private function defaults(): array
    {
        $parts = [];
        foreach (PwaPart::cases() as $part) {
            $parts[$part->value] = ['enabled' => true, 'roles' => $part->defaultRoles()];
        }

        return $parts;
    }
}
