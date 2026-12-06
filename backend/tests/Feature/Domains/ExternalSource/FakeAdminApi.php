<?php

namespace Tests\Feature\Domains\ExternalSource;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * An in-memory admin API (contract v1, ADR 0018) for tests: /meta, list with since + cursor and tombstones,
 * writes with If-Match (412/428), 400 with a Dutch message, bearer token check. Several can run side by side,
 * each on its own base URL, so tests cover more than one source.
 */
final class FakeAdminApi
{
    /** @var array<string, array<string, array<string, mixed>>> collection => id => item */
    public array $items = [];

    /** @var list<Request> */
    public array $requests = [];

    /** Forces the next answers to this status (e.g. 401, 500), or null for normal behaviour. */
    public ?int $failWith = null;

    public string $contractVersion = '1.0.0';

    private int $clock = 1_733_000_000_000;

    /**
     * @param  list<array<string, mixed>>  $collections  as /meta lists them
     */
    public function __construct(public readonly string $baseUrl, public readonly string $token, public array $collections) {}

    /** Registers this fake with Http::fake(). Call once per fake; Laravel merges the stubs. */
    public function register(): self
    {
        Http::fake([rtrim($this->baseUrl, '/').'/api/admin/v1/*' => fn (Request $request): PromiseInterface => $this->handle($request)]);

        return $this;
    }

    /**
     * Adds or replaces an item at the source, as if the app itself changed it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function put(string $collection, string $id, array $data, ?int $deviceTime = null): array
    {
        // Like a real source with offline devices: version is the (device) updatedAt, changedAt the server time.
        $changedAt = $this->tick();
        $version = $deviceTime ?? $changedAt;
        $item = ['id' => $id, ...$data, 'version' => $version, 'updatedAt' => $version, 'changedAt' => $changedAt];
        $this->items[$collection][$id] = $item;

        return $item;
    }

    /** Deletes an item at the source: a tombstone with a newer version. */
    public function tombstone(string $collection, string $id): void
    {
        $changedAt = $this->tick();
        $this->items[$collection][$id] = ['id' => $id, 'updatedAt' => $changedAt, 'changedAt' => $changedAt, 'deleted' => true];
    }

    private function tick(): int
    {
        return ++$this->clock;
    }

    private function handle(Request $request): PromiseInterface
    {
        $this->requests[] = $request;
        if ($this->failWith !== null) {
            return Http::response(['error' => 'fail'], $this->failWith);
        }
        if ($request->header('Authorization') !== ['Bearer '.$this->token]) {
            return Http::response(['error' => 'unauthorized'], 401);
        }
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $parts = array_values(array_filter(explode('/', substr($path, strlen('/api/admin/v1')))));
        $method = $request->method();

        if ($parts === ['meta']) {
            return Http::response(['contractVersion' => $this->contractVersion, 'app' => 'fake', 'appVersion' => '0.1.0', 'serverTime' => $this->clock, 'collections' => $this->collections]);
        }
        $collection = $parts[0] ?? '';
        if (! $this->known($collection)) {
            return Http::response(['error' => 'not_found'], 404);
        }
        $id = isset($parts[1]) ? rawurldecode($parts[1]) : null;

        return match (true) {
            $method === 'GET' && $id === null => $this->list($request, $collection),
            $method === 'POST' && $id === null => $this->create($request, $collection),
            $method === 'PUT' && $id !== null => $this->update($request, $collection, $id),
            $method === 'DELETE' && $id !== null => $this->delete($request, $collection, $id),
            default => Http::response(['error' => 'method_not_allowed'], 405),
        };
    }

    private function known(string $collection): bool
    {
        foreach ($this->collections as $description) {
            if (($description['name'] ?? null) === $collection) {
                return true;
            }
        }

        return false;
    }

    private function list(Request $request, string $collection): PromiseInterface
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $since = is_numeric($query['since'] ?? null) ? (int) $query['since'] : null;
        $limit = is_numeric($query['limit'] ?? null) ? (int) $query['limit'] : 500;
        $offset = is_numeric($query['cursor'] ?? null) ? (int) $query['cursor'] : 0;

        // Filter and order on the server's change time (falls back to updatedAt for hand-made items), with >= as the real source does.
        $changed = fn (array $item): int => is_int($item['changedAt'] ?? null) ? $item['changedAt'] : (is_int($item['updatedAt'] ?? null) ? $item['updatedAt'] : 0);
        $items = array_values(array_filter($this->items[$collection] ?? [], fn (array $item): bool => $since === null || $changed($item) >= $since));
        usort($items, fn (array $a, array $b): int => $changed($a) <=> $changed($b));
        $page = array_slice($items, $offset, $limit);
        $next = $offset + $limit < count($items) ? (string) ($offset + $limit) : null;

        return Http::response(['items' => $page, 'nextCursor' => $next, 'serverTime' => $this->clock]);
    }

    private function create(Request $request, string $collection): PromiseInterface
    {
        /** @var array<string, mixed> $data */
        $data = $request->data();
        if (($data['title'] ?? '') === 'weiger') {
            return Http::response(['error' => 'invalid', 'message' => "Titel is niet toegestaan.\nRegel twee"], 400);
        }

        return Http::response($this->put($collection, (string) Str::uuid(), $data), 201);
    }

    private function update(Request $request, string $collection, string $id): PromiseInterface
    {
        $current = $this->items[$collection][$id] ?? null;
        if ($current === null || ($current['deleted'] ?? false)) {
            return Http::response(['error' => 'not_found'], 404);
        }
        $ifMatch = $request->header('If-Match')[0] ?? null;
        if ($ifMatch === null) {
            return Http::response(['error' => 'precondition_required'], 428);
        }
        if (! is_numeric($ifMatch) || (int) $ifMatch !== $current['updatedAt']) {
            return Http::response(['error' => 'version_conflict', 'current' => $current], 412);
        }
        /** @var array<string, mixed> $changes */
        $changes = $request->data();
        $data = array_diff_key($current, array_flip(['id', 'version', 'updatedAt', 'changedAt']));

        return Http::response($this->put($collection, $id, [...$data, ...$changes]));
    }

    private function delete(Request $request, string $collection, string $id): PromiseInterface
    {
        $current = $this->items[$collection][$id] ?? null;
        if ($current === null) {
            return Http::response(['error' => 'not_found'], 404);
        }
        $ifMatch = $request->header('If-Match')[0] ?? null;
        if (! is_numeric($ifMatch) || (int) $ifMatch !== $current['updatedAt']) {
            return Http::response(['error' => 'version_conflict', 'current' => $current], 412);
        }
        $this->tombstone($collection, $id);

        return Http::response(null, 204);
    }
}
