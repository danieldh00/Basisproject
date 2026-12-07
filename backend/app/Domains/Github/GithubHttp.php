<?php

namespace App\Domains\Github;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * One request to the GitHub REST API with the shared headers, timeouts and error mapping (ADR 0017, 0021).
 * A failure becomes a GithubSyncFailed with a short code; the response body never ends up in the message.
 */
final class GithubHttp
{
    /**
     * @param  array<string, string|int>  $query
     * @param  array<string, mixed>  $body
     *
     * @throws GithubSyncFailed
     */
    public function send(string $method, string $path, #[SensitiveParameter] ?string $bearer, array $query = [], array $body = []): Response
    {
        $request = Http::baseUrl(config()->string('services.github.api_url'))
            ->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'])
            ->connectTimeout(5)
            ->timeout(15);
        if ($bearer !== null) {
            $request = $request->withToken($bearer);
        }
        if ($query !== []) {
            $request = $request->withQueryParameters($query);
        }

        try {
            $response = $body === [] ? $request->send($method, $path) : $request->send($method, $path, ['json' => $body]);
        } catch (ConnectionException $e) {
            throw new GithubSyncFailed(GithubSyncError::Unreachable, $e->getMessage());
        }
        $this->guard($response);

        return $response;
    }

    /**
     * The decoded JSON object of a response, or invalid_response.
     *
     * @return array<array-key, mixed>
     *
     * @throws GithubSyncFailed
     */
    public static function object(Response $response): array
    {
        $body = $response->json();
        if (! is_array($body) || array_is_list($body)) {
            throw new GithubSyncFailed(GithubSyncError::InvalidResponse, 'not an object');
        }

        return $body;
    }

    private function guard(Response $response): void
    {
        if ($response->successful()) {
            return;
        }
        $status = $response->status();
        $message = $response->json('message');
        // A secondary rate limit can come as a 403 without the usual headers; GitHub then says so in the message.
        $secondary = is_string($message) && stripos($message, 'rate limit') !== false;
        $rateLimited = $status === 429 || ($status === 403 && ($response->header('x-ratelimit-remaining') === '0' || $response->header('retry-after') !== '' || $secondary));
        throw new GithubSyncFailed(match (true) {
            $rateLimited => GithubSyncError::RateLimited,
            $status === 401 || $status === 403 => GithubSyncError::Unauthorized,
            $status === 404 || $status === 410 => GithubSyncError::NotFound,
            $status >= 500 => GithubSyncError::Unreachable,
            default => GithubSyncError::InvalidResponse,
        }, "HTTP {$status}", $status);
    }
}
