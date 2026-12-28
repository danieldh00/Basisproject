<?php

namespace App\Domains\ExternalSource\Client;

use App\Domains\ExternalSource\FieldValues;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use stdClass;

/**
 * Talks to one source's admin API, contract v1 (ADR 0018): GET /meta, list with since + cursor (tombstones
 * included), and writes with If-Match. Runs in the queue worker only (the app container has no egress).
 * Every answer is validated before use: a source is outside our trust boundary.
 */
final class AdminApiClient
{
    public const string PATH = '/api/admin/v1';

    public const int PAGE_SIZE = 500;

    /** Largest record we mirror (JSON-encoded data); bigger items are an invalid answer. */
    private const int MAX_ITEM_BYTES = 262144;

    public function __construct(private readonly MetaParser $metaParser) {}

    /**
     * @throws SourceRequestFailed
     */
    public function meta(string $baseUrl, SourceCredentials $credentials, string $requestId): ContractMeta
    {
        $response = $this->send(fn (PendingRequest $http) => $http->get('/meta'), $baseUrl, $credentials, $requestId);
        $this->guard($response);

        return $this->metaParser->parse($response->json());
    }

    /**
     * One page of changes since $since (epoch ms, null = everything).
     *
     * @param  list<string>  $fields  field names from /meta; other keys in an item are dropped
     *
     * @throws SourceRequestFailed
     */
    public function list(string $baseUrl, SourceCredentials $credentials, string $requestId, string $collection, array $fields, ?int $since, ?string $cursor): RemotePage
    {
        $query = ['limit' => self::PAGE_SIZE];
        if ($since !== null) {
            $query['since'] = $since;
        }
        if ($cursor !== null) {
            $query['cursor'] = $cursor;
        }
        $response = $this->send(fn (PendingRequest $http) => $http->get('/'.rawurlencode($collection), $query), $baseUrl, $credentials, $requestId);
        $this->guard($response);

        $body = self::body($response);
        $validator = Validator::make($body ?? [], [
            'items' => ['present', 'array', 'list', 'max:'.self::PAGE_SIZE],
            'nextCursor' => ['nullable', 'string', 'max:500'],
        ]);
        if ($body === null || $validator->fails()) {
            throw new SourceRequestFailed(SourceError::InvalidResponse, 'list: '.implode(', ', $validator->errors()->keys()));
        }
        /** @var array{items: list<mixed>, nextCursor?: string|null} $valid */
        $valid = $validator->validated();
        $items = array_map(fn (mixed $item): RemoteItem => $this->item($item, $fields), $valid['items']);
        $next = $valid['nextCursor'] ?? null;

        // A cursor with an empty page would loop forever.
        return new RemotePage($items, $items === [] ? null : $next);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     *
     * @throws SourceRequestFailed
     */
    public function create(string $baseUrl, SourceCredentials $credentials, string $requestId, string $collection, array $data, array $fields): RemoteItem
    {
        $response = $this->send(fn (PendingRequest $http) => $http->post('/'.rawurlencode($collection), $data), $baseUrl, $credentials, $requestId);
        $this->guardWrite($response, $fields);

        return $this->item(json_decode($response->body()), $fields);
    }

    /**
     * @param  array<string, mixed>  $data  editable fields only
     * @param  list<string>  $fields
     *
     * @throws SourceRequestFailed
     */
    public function update(string $baseUrl, SourceCredentials $credentials, string $requestId, string $collection, string $id, int $version, array $data, array $fields): RemoteItem
    {
        $response = $this->send(
            fn (PendingRequest $http) => $http->withHeaders(['If-Match' => (string) $version])->put('/'.rawurlencode($collection).'/'.rawurlencode($id), $data),
            $baseUrl, $credentials, $requestId,
        );
        $this->guardWrite($response, $fields);

        return $this->item(json_decode($response->body()), $fields);
    }

    /**
     * @param  list<string>  $fields
     *
     * @throws SourceRequestFailed
     */
    public function delete(string $baseUrl, SourceCredentials $credentials, string $requestId, string $collection, string $id, int $version, array $fields): void
    {
        $response = $this->send(
            fn (PendingRequest $http) => $http->withHeaders(['If-Match' => (string) $version])->delete('/'.rawurlencode($collection).'/'.rawurlencode($id)),
            $baseUrl, $credentials, $requestId,
        );
        $this->guardWrite($response, $fields);
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(callable $call, string $baseUrl, SourceCredentials $credentials, string $requestId): Response
    {
        $http = Http::baseUrl(rtrim($baseUrl, '/').self::PATH)
            ->withHeaders([...$credentials->headers(), 'Accept' => 'application/json', 'X-Request-Id' => $requestId])
            // A redirect could carry the bearer token to another host.
            ->withoutRedirecting()
            ->connectTimeout(5)
            ->timeout(20);

        try {
            return $call($http);
        } catch (ConnectionException $e) {
            throw new SourceRequestFailed(SourceError::Unreachable, $e->getMessage());
        }
    }

    /**
     * @param  list<string>  $fields
     */
    private function guardWrite(Response $response, array $fields): void
    {
        $status = $response->status();
        if ($status === 412) {
            $current = self::body($response)['current'] ?? null;
            throw new VersionConflict($current instanceof stdClass ? $this->item($current, $fields) : null);
        }
        if ($status === 400 || $status === 422) {
            $message = $response->json('message');
            throw new WriteRejected($this->clean(is_string($message) ? $message : ''), $status);
        }
        $this->guard($response);
    }

    /**
     * The answer with its objects as objects (FieldValues), not as arrays like Response::json() does.
     *
     * @return array<string, mixed>|null
     */
    private static function body(Response $response): ?array
    {
        return FieldValues::of(json_decode($response->body()));
    }

    private function guard(Response $response): void
    {
        if ($response->successful()) {
            return;
        }
        $status = $response->status();
        throw new SourceRequestFailed(match (true) {
            $status === 429 => SourceError::RateLimited,
            $status === 401 => SourceError::Unauthorized,
            $status === 403 => SourceError::Forbidden,
            // A source without tokens hides its admin API entirely (404).
            $status === 404 || $status === 405 || $status === 410 => SourceError::NotFound,
            $status >= 500 => SourceError::Unreachable,
            default => SourceError::InvalidResponse,
        }, "HTTP {$status}");
    }

    /**
     * @param  list<string>  $fields
     */
    private function item(mixed $item, array $fields): RemoteItem
    {
        $item = FieldValues::of($item);
        if ($item === null) {
            throw new SourceRequestFailed(SourceError::InvalidResponse, 'item: not an object');
        }
        $validator = Validator::make($item, [
            'id' => ['required', 'string', 'max:200', 'regex:/^[\w.:@-]+$/'],
            // `version` is the contract's name; `updatedAt` is the same value and enough for a tombstone.
            'version' => ['required_without:updatedAt', 'integer', 'min:0'],
            'updatedAt' => ['required_without:version', 'integer', 'min:0'],
            'changedAt' => ['sometimes', 'integer', 'min:0'],
            'deleted' => ['sometimes', 'boolean:strict'],
        ]);
        if ($validator->fails()) {
            throw new SourceRequestFailed(SourceError::InvalidResponse, 'item: '.implode(', ', $validator->errors()->keys()));
        }
        $data = array_intersect_key($item, array_flip($fields));
        if (strlen((string) json_encode($data)) > self::MAX_ITEM_BYTES) {
            throw new SourceRequestFailed(SourceError::InvalidResponse, 'item: too large');
        }
        // Strict: a number sent as text is a contract error, not something to juggle (the cursor depends on it).
        $version = $item['version'] ?? $item['updatedAt'];
        $changedAt = $item['changedAt'] ?? null;
        if (! is_int($version) || ! is_string($item['id']) || ($changedAt !== null && ! is_int($changedAt))) {
            throw new SourceRequestFailed(SourceError::InvalidResponse, 'item: version, updatedAt or changedAt is not a number');
        }

        return new RemoteItem($item['id'], $version, ($item['deleted'] ?? false) === true, $data, $changedAt);
    }

    /** One line, no control characters, at most 500 characters: safe to store and show as text. */
    private function clean(string $message): string
    {
        $message = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $message));

        return mb_substr($message, 0, 500);
    }
}
