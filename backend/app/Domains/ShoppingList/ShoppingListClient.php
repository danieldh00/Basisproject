<?php

namespace App\Domains\ShoppingList;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the integration API of the list app (ADR 0063): `GET /api/integration/v1/lists` and
 * `POST /api/integration/v1/items`, Bearer token. The items answer may carry `stores` (item text => shop); it is
 * returned as a count per shop. The address and token are the owner's own settings.
 */
final class ShoppingListClient
{
    public function __construct(private readonly ShoppingListConnection $connection) {}

    /** @return list<array{entity_id: string, name: string, open_count: int}> */
    public function lists(): array
    {
        $body = $this->send(fn (PendingRequest $http, string $url) => $http->get($url.'/api/integration/v1/lists'));
        $lists = [];
        foreach (array_values($body) as $row) {
            if (is_array($row) && is_string($row['entity_id'] ?? null) && is_string($row['name'] ?? null)) {
                $lists[] = ['entity_id' => $row['entity_id'], 'name' => $row['name'], 'open_count' => is_int($row['open_count'] ?? null) ? $row['open_count'] : 0];
            }
        }

        return $lists;
    }

    /**
     * @param  list<array{name: string, quantity: float|int|null, unit: string|null}>  $items
     * @return array{added: int, reopened: int, skipped: list<string>, stores: array<string, int>}
     */
    public function push(string $list, string $source, array $items, string $key): array
    {
        $body = $this->send(fn (PendingRequest $http, string $url) => $http->withHeaders(['Idempotency-Key' => $key])->post($url.'/api/integration/v1/items', ['list' => $list, 'source' => $source, 'items' => $items]));
        $skipped = [];
        foreach (is_array($body['skipped'] ?? null) ? $body['skipped'] : [] as $row) {
            if (is_array($row) && is_string($row['name'] ?? null)) {
                $skipped[] = $row['name'];
            }
        }

        $stores = [];
        foreach (is_array($body['stores'] ?? null) ? $body['stores'] : [] as $store) {
            if (is_string($store) && $store !== '') {
                $store = mb_substr($store, 0, 100);
                $stores[$store] = ($stores[$store] ?? 0) + 1;
            }
        }

        return [
            'added' => is_array($body['added'] ?? null) ? count($body['added']) : (is_int($body['added'] ?? null) ? $body['added'] : 0),
            'reopened' => is_array($body['reopened'] ?? null) ? count($body['reopened']) : (is_int($body['reopened'] ?? null) ? $body['reopened'] : 0),
            'skipped' => $skipped,
            'stores' => $stores,
        ];
    }

    /**
     * Everything the list app knows (lists, items, shops, templates, settings, catalogue, history), for the one-off
     * import into the dashboard (ADR 0073). Older versions of the list app have no such route.
     *
     * @return array<mixed>
     */
    public function export(): array
    {
        return $this->send(fn (PendingRequest $http, string $url) => $http->timeout(30)->get($url.'/api/integration/v1/export'), 'De lijstenapp is te oud voor deze import. Werk de add-on bij (versie 0.15.0 of nieuwer) en probeer het opnieuw.');
    }

    /**
     * @param  callable(PendingRequest, string): Response  $call
     * @return array<mixed>
     */
    private function send(callable $call, ?string $notFound = null): array
    {
        $connection = $this->connection->get() ?? throw new ShoppingListUnavailable('De boodschappenlijst is nog niet gekoppeld.');
        try {
            $response = $call(Http::withToken($connection['token'])->acceptJson()->connectTimeout(5)->timeout(15), $connection['url']);
        } catch (ConnectionException) {
            throw new ShoppingListUnavailable('De boodschappenlijst is niet bereikbaar. Controleer het adres en of de app aanstaat.');
        }
        if ($response->status() === 404 && $notFound !== null) {
            throw new ShoppingListUnavailable($notFound);
        }
        if ($response->status() === 401 || $response->status() === 404) {
            throw new ShoppingListUnavailable('De boodschappenlijst weigert het token of de koppeling staat daar uit. Controleer het token.');
        }
        if ($response->failed()) {
            throw new ShoppingListUnavailable('De boodschappenlijst gaf een fout ('.$response->status().'). Probeer het later opnieuw.');
        }
        $json = $response->json();

        return is_array($json) ? $json : [];
    }
}
