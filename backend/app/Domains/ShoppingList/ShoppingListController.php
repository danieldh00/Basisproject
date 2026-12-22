<?php

namespace App\Domains\ShoppingList;

use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Settings and use of the shopping list integration (ADR 0063). Owner only (RestrictMembers). */
final class ShoppingListController
{
    public function __construct(private readonly ShoppingListConnection $connection) {}

    public function show(): JsonResponse
    {
        return new JsonResponse(['data' => $this->connection->status()]);
    }

    public function update(SaveConnectionRequest $request): JsonResponse
    {
        $token = $request->input('token');
        $this->connection->save($request->string('url')->toString(), is_string($token) && $token !== '' ? $token : null);

        return new JsonResponse(['data' => $this->connection->status()]);
    }

    public function destroy(): JsonResponse
    {
        $this->connection->forget();

        return new JsonResponse(['data' => $this->connection->status()]);
    }

    /** The call runs on the queue worker (the app has no egress): 202 with a token to poll. */
    public function lists(): JsonResponse
    {
        return $this->queue('lists', []);
    }

    public function send(SendItemsRequest $request): JsonResponse
    {
        $items = [];
        /** @var array<int, array{name: string, quantity?: mixed, unit?: mixed}> $given */
        $given = $request->input('items');
        foreach ($given as $item) {
            $quantity = $item['quantity'] ?? null;
            $unit = $item['unit'] ?? null;
            $items[] = [
                'name' => trim($item['name']),
                'quantity' => is_numeric($quantity) ? round((float) $quantity, 3) : null,
                'unit' => is_string($unit) && $unit !== '' ? $unit : null,
            ];
        }
        $source = $request->input('source');

        return $this->queue('send', [
            'list' => $request->string('list')->toString(),
            'source' => is_string($source) && $source !== '' ? $source : 'dashboard',
            'items' => $items,
            'key' => Str::uuid()->toString(),
        ]);
    }

    /** Loads everything of the list app into the dashboard (ADR 0073). The worker fetches and imports; poll the result. */
    public function importFromApp(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->role === UserRole::Owner, 403);

        return $this->queue('import', ['user' => $user->id, 'replace' => $request->boolean('replace')]);
    }

    /** pending, or the outcome of the call; 404 once the answer has expired or the token is unknown. */
    public function result(string $token): JsonResponse
    {
        $result = Cache::get(ShoppingListCallJob::cacheKey($token));
        if (! is_array($result)) {
            return new JsonResponse(['message' => 'Onbekend of verlopen.'], 404);
        }
        if (($result['status'] ?? null) === 'error') {
            return new JsonResponse(['message' => is_string($result['message'] ?? null) ? $result['message'] : 'Mislukt.', 'code' => 'shopping_list_unavailable'], 502);
        }

        return new JsonResponse(['data' => $result]);
    }

    /**
     * @param  'lists'|'send'|'import'  $kind
     * @param  array{list?: string, source?: string, items?: list<array{name: string, quantity: float|int|null, unit: string|null}>, key?: string, user?: string, replace?: bool}  $payload
     */
    private function queue(string $kind, array $payload): JsonResponse
    {
        if ($this->connection->get() === null) {
            return new JsonResponse(['message' => 'De boodschappenlijst is nog niet gekoppeld.', 'code' => 'shopping_list_unavailable'], 502);
        }
        $token = Str::uuid()->toString();
        ShoppingListCallJob::begin($token);
        ShoppingListCallJob::dispatch($token, $kind, $payload);

        return new JsonResponse(['data' => ['token' => $token]], 202);
    }
}
