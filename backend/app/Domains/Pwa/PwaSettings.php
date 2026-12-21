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
 * new part works without a migration. Per user the owner can override a part (`users`: user id => part => allow|deny, ADR 0065);
 * the override wins over the roles, never over the module or part switch. Read on every PWA request, so cached for 30
 * seconds; a change clears it.
 */
final class PwaSettings
{
    private const string KEY = 'pwa';

    private const string CACHE_KEY = 'pwa:settings';

    /** Roles an owner can link to a part. Builders are left out on purpose. */
    public const array ROLES = ['owner', 'member'];

    /** Per-user override values. A missing entry means: follow the role. */
    public const array OVERRIDES = ['allow', 'deny'];

    /**
     * @return array{enabled: bool, parts: array<string, array{enabled: bool, roles: list<string>}>, users: array<string, array<string, string>>}
     */
    public function all(): array
    {
        try {
            /** @var array{enabled: bool, parts: array<string, array{enabled: bool, roles: list<string>}>, users: array<string, array<string, string>>} $settings */
            $settings = Cache::remember(self::CACHE_KEY, 30, fn (): array => $this->read());
        } catch (Throwable) {
            // Fail closed: the module is off when the setting cannot be read.
            return ['enabled' => false, 'parts' => $this->defaults(), 'users' => []];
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
        // A recipes account (ADR 0062) has a fixed scope: Recipes, Lists (the shared shopping list, ADR 0073) and Push, no matter what the roles list says.
        if ($user->role === UserRole::Recipes) {
            return $settings['enabled']
                && in_array($part, [PwaPart::Recipes, PwaPart::Lists, PwaPart::Push], true)
                && $settings['parts'][$part->value]['enabled'];
        }

        if (! $settings['enabled'] || ! $settings['parts'][$part->value]['enabled']) {
            return false;
        }
        $override = $settings['users'][$user->id][$part->value] ?? null;
        if ($override !== null) {
            return $override === 'allow';
        }

        return in_array($user->role->value, $settings['parts'][$part->value]['roles'], true);
    }

    /**
     * What the role alone says per part (ignoring the user's overrides), for the hints in the user panel.
     *
     * @return array<string, bool>
     */
    public function roleAllows(User $user): array
    {
        $settings = $this->all();
        $result = [];
        foreach (PwaPart::values() as $name) {
            $result[$name] = $settings['enabled'] && $settings['parts'][$name]['enabled']
                && in_array($user->role->value, $settings['parts'][$name]['roles'], true);
        }

        return $result;
    }

    /**
     * The user's overrides per part: 'follow' (no override), 'allow' or 'deny'.
     *
     * @return array<string, string>
     */
    public function overridesOf(User $user): array
    {
        $stored = $this->all()['users'][$user->id] ?? [];
        $result = [];
        foreach (PwaPart::values() as $name) {
            $result[$name] = $stored[$name] ?? 'follow';
        }

        return $result;
    }

    /**
     * Stores the overrides of one user; 'follow' removes the override. Call inside the transaction that also writes the audit line.
     *
     * @param  array<string, string>  $modes  part => follow|allow|deny
     */
    public function setUserOverrides(string $targetId, array $modes, string $actorId): void
    {
        $stored = $this->rawStored();
        $users = is_array($stored['users'] ?? null) ? $stored['users'] : [];
        $clean = [];
        foreach (PwaPart::values() as $name) {
            if (in_array($modes[$name] ?? 'follow', self::OVERRIDES, true)) {
                $clean[$name] = $modes[$name];
            }
        }
        if ($clean === []) {
            unset($users[$targetId]);
        } else {
            $users[$targetId] = $clean;
        }
        $stored['users'] = $users;
        $this->write($stored, $actorId);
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
        $stored = $this->rawStored();
        $this->write(['enabled' => $enabled, 'parts' => $parts, 'users' => $stored['users'] ?? []], $userId);
    }

    /** @return array<mixed> */
    private function rawStored(): array
    {
        $raw = DB::table('app_settings')->where('key', self::KEY)->lockForUpdate()->value('value');
        $stored = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($stored) ? $stored : [];
    }

    /** @param  array<mixed>  $value */
    private function write(array $value, string $userId): void
    {
        DB::table('app_settings')->upsert(
            [['id' => (string) Str::uuid7(), 'key' => self::KEY, 'value' => json_encode($value), 'updated_by' => $userId, 'updated_at' => now()]],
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
     * @return array{enabled: bool, parts: array<string, array{enabled: bool, roles: list<string>}>, users: array<string, array<string, string>>}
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

        $users = [];
        foreach (is_array($stored['users'] ?? null) ? $stored['users'] : [] as $id => $modes) {
            if (! is_string($id) || ! is_array($modes)) {
                continue;
            }
            foreach (PwaPart::values() as $name) {
                if (in_array($modes[$name] ?? null, self::OVERRIDES, true)) {
                    $users[$id][$name] = $modes[$name];
                }
            }
        }

        return ['enabled' => ($stored['enabled'] ?? true) !== false, 'parts' => $parts, 'users' => $users];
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
