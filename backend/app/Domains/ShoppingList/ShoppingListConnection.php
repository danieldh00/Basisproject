<?php

namespace App\Domains\ShoppingList;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Where the shopping list integration lives: the address of the list app and its Bearer token (ADR 0063). The token is
 * stored encrypted with APP_KEY in `app_settings` and never sent back to the browser, only its last four characters.
 */
final class ShoppingListConnection
{
    private const string KEY = 'shopping_list';

    /** @return array{url: string, token: string}|null */
    public function get(): ?array
    {
        $raw = DB::table('app_settings')->where('key', self::KEY)->value('value');
        $value = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($value) || ! is_string($value['url'] ?? null) || ! is_string($value['token'] ?? null)) {
            return null;
        }

        return ['url' => $value['url'], 'token' => Crypt::decryptString($value['token'])];
    }

    /**
     * What the settings screen may know: whether it is set, the address and a hint of the token.
     *
     * @return array{configured: bool, url: string|null, token_hint: string|null}
     */
    public function status(): array
    {
        $connection = $this->get();

        return [
            'configured' => $connection !== null,
            'url' => $connection['url'] ?? null,
            'token_hint' => $connection === null ? null : substr($connection['token'], -4),
        ];
    }

    /** Saves the address; a null token keeps the stored one (only possible when there is one). */
    public function save(string $url, ?string $token): void
    {
        $token ??= $this->get()['token'] ?? null;
        if ($token === null) {
            return;
        }
        $value = json_encode(['url' => rtrim($url, '/'), 'token' => Crypt::encryptString($token)]);
        $updated = DB::table('app_settings')->where('key', self::KEY)->update(['value' => $value, 'updated_at' => now()]);
        if ($updated === 0) {
            DB::table('app_settings')->insertOrIgnore(['id' => (string) Str::uuid7(), 'key' => self::KEY, 'value' => $value, 'updated_at' => now()]);
        }
    }

    public function forget(): void
    {
        DB::table('app_settings')->where('key', self::KEY)->delete();
    }
}
