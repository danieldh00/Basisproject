<?php

namespace App\Domains\ShoppingList;

use App\Domains\Lists\Cast;
use App\Domains\Lists\ListImporter;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * One call to the list app, run by the queue worker: the app container has no egress (ADR 0063), only the worker may
 * talk to the list app. The outcome is kept in the cache under `$token` for a short time; the screen polls it.
 */
final class ShoppingListCallJob implements ShouldQueue
{
    use Queueable;

    public const int KEEP_SECONDS = 300;

    public int $tries = 1;

    public int $timeout = 40;

    /**
     * @param  'lists'|'send'|'import'  $kind
     * @param  array{list?: string, source?: string, items?: list<array{name: string, quantity: float|int|null, unit: string|null}>, key?: string, user?: string, replace?: bool}  $payload
     */
    public function __construct(public readonly string $token, public readonly string $kind, public readonly array $payload = []) {}

    public static function cacheKey(string $token): string
    {
        return 'shopping-list:call:'.$token;
    }

    public static function begin(string $token): void
    {
        Cache::put(self::cacheKey($token), ['status' => 'pending'], self::KEEP_SECONDS);
    }

    public function handle(ShoppingListClient $client, ListImporter $importer): void
    {
        try {
            $data = match ($this->kind) {
                'lists' => $client->lists(),
                'import' => $this->import($client, $importer),
                default => $client->push($this->payload['list'] ?? '', $this->payload['source'] ?? 'dashboard', $this->payload['items'] ?? [], $this->payload['key'] ?? $this->token),
            };
            Cache::put(self::cacheKey($this->token), ['status' => 'done', 'data' => $data], self::KEEP_SECONDS);
        } catch (ShoppingListUnavailable $e) {
            Cache::put(self::cacheKey($this->token), ['status' => 'error', 'message' => $e->getMessage()], self::KEEP_SECONDS);
        }
    }

    /**
     * The owner's import of the list app into the dashboard: fetch the export and load it in this job, so the data
     * never passes through the browser.
     *
     * @return list<string> one line per list
     */
    private function import(ShoppingListClient $client, ListImporter $importer): array
    {
        $owner = User::query()->select(['id', 'role'])->find($this->payload['user'] ?? '');
        if ($owner === null) {
            throw new ShoppingListUnavailable('Onbekende gebruiker.');
        }

        return $importer->import(Cast::map($client->export()), $owner, $this->payload['replace'] ?? false);
    }

    public function failed(): void
    {
        Cache::put(self::cacheKey($this->token), ['status' => 'error', 'message' => 'De boodschappenlijst gaf geen antwoord. Probeer het later opnieuw.'], self::KEEP_SECONDS);
    }
}
