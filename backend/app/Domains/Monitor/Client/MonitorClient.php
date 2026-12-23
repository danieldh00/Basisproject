<?php

namespace App\Domains\Monitor\Client;

use App\Domains\Monitor\Monitor;
use App\Domains\Monitor\MonitorCredential;
use App\Domains\Monitor\MonitorUrl;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * Makes the calls of the status monitor (ADR 0071). Runs in the queue worker only: the app container has no egress.
 * No redirect is followed (a redirect would carry the token to another host), the answer is size-limited, and a
 * failure becomes a short code, never the text the other side sent. Never throws for an unhealthy application:
 * that is a CheckResult in state down.
 */
final class MonitorClient
{
    private const int HEALTH_MAX_BYTES = 262144;

    private const int HTTP_MAX_BYTES = 5242880;

    /** Whether the running call was cut off at the size limit. */
    private bool $tooLarge = false;

    public function check(Monitor $monitor, ?MonitorCredential $credential): CheckResult
    {
        $addresses = MonitorUrl::addresses($monitor->url);
        if ($addresses === null) {
            return new CheckResult('down', error: 'blocked_url');
        }
        if ($monitor->kind === 'health' && $credential === null) {
            return new CheckResult('down', error: 'no_secret');
        }
        if ($addresses === []) {
            return new CheckResult('down', error: 'unreachable');
        }
        $started = hrtime(true);
        try {
            $response = $this->request($monitor, $credential, $addresses, $monitor->kind === 'health' ? self::HEALTH_MAX_BYTES : self::HTTP_MAX_BYTES)->get($monitor->url);
        } catch (Throwable $e) {
            return new CheckResult('down', latencyMs: self::since($started), error: $this->transportError($e));
        }
        $latency = self::since($started);
        $status = $response->status();

        if ($monitor->kind === 'http') {
            return $status === $monitor->expected_status
                ? new CheckResult('up', $status, $latency)
                : new CheckResult('down', $status, $latency, 'unexpected_status');
        }

        // A health API may answer 503 with a valid body when it reports itself down; the body then tells more.
        if ($status !== 200 && $status !== 503) {
            return new CheckResult('down', $status, $latency, self::statusError($status));
        }
        try {
            $parsed = HealthParser::health($this->json($response));
        } catch (MonitorFailure $e) {
            return new CheckResult('down', $status, $latency, $e->reason);
        }
        $state = $status === 503 && $parsed['state'] === 'up' ? 'down' : $parsed['state'];

        return new CheckResult($state, $status, $latency, $state === 'down' ? 'reported_down' : null, $parsed['version'], $parsed['details']);
    }

    /**
     * The urgent log entries since the stored cursor (or, on the first call, since an hour ago).
     *
     * @throws MonitorFailure
     */
    public function logs(Monitor $monitor, MonitorCredential $credential): LogPage
    {
        $url = rtrim($monitor->url, '/').'/logs';
        $addresses = MonitorUrl::addresses($url);
        if ($addresses === null || $addresses === []) {
            throw new MonitorFailure($addresses === null ? 'blocked_url' : 'unreachable');
        }
        $query = ['min_level' => $monitor->min_level, 'limit' => 100];
        if ($monitor->log_cursor !== null && $monitor->log_cursor !== '') {
            $query['cursor'] = $monitor->log_cursor;
        } else {
            $query['since_time'] = CarbonImmutable::now()->subHour()->utc()->format('Y-m-d\TH:i:s\Z');
        }
        try {
            $response = $this->request($monitor, $credential, $addresses, self::HEALTH_MAX_BYTES)->get($url, $query);
        } catch (Throwable $e) {
            throw new MonitorFailure($this->transportError($e));
        }
        if ($response->status() !== 200) {
            throw new MonitorFailure(self::statusError($response->status()));
        }

        return HealthParser::logs($this->json($response), $monitor->min_level, $monitor->log_cursor ?? '');
    }

    /**
     * @param  non-empty-list<string>  $addresses  the checked addresses of the monitor's host
     */
    private function request(Monitor $monitor, ?MonitorCredential $credential, array $addresses, int $maxBytes): PendingRequest
    {
        $this->tooLarge = false;
        $request = Http::withHeaders(['Accept' => $monitor->kind === 'health' ? 'application/json' : '*/*', 'User-Agent' => 'Dashboard-Status-Monitor/1'])
            ->connectTimeout(5)
            ->timeout(10)
            ->withoutRedirecting()
            ->withOptions([
                ...MonitorUrl::pinned($monitor->url, $addresses),
                'on_headers' => static function (ResponseInterface $response) use ($maxBytes): void {
                    if ((int) $response->getHeaderLine('Content-Length') > $maxBytes) {
                        throw new RuntimeException('too_large');
                    }
                },
                // An answer without a length is cut off as soon as it passes the limit.
                'progress' => fn (int $total, int $downloaded): bool => $this->tooLarge = $downloaded > $maxBytes,
            ]);
        if ($monitor->kind === 'health' && $credential !== null) {
            $request = $request->withToken($credential->token);
            if ($credential->access_client_id !== null && $credential->access_client_secret !== null) {
                $request = $request->withHeaders(['CF-Access-Client-Id' => $credential->access_client_id, 'CF-Access-Client-Secret' => $credential->access_client_secret]);
            }
        }

        return $request;
    }

    /**
     * @throws MonitorFailure
     */
    private function json(Response $response): mixed
    {
        if (strlen($response->body()) > self::HEALTH_MAX_BYTES) {
            throw new MonitorFailure('invalid_response');
        }
        $json = json_decode($response->body(), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new MonitorFailure('invalid_response');
        }

        return $json;
    }

    private static function since(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }

    private static function statusError(int $status): string
    {
        return match (true) {
            $status === 401 => 'unauthorized',
            $status === 403 => 'forbidden',
            $status === 404 => 'not_found',
            $status === 429 => 'rate_limited',
            default => 'unexpected_status',
        };
    }

    private function transportError(Throwable $e): string
    {
        $message = $e->getMessage();

        return match (true) {
            $this->tooLarge, str_contains($message, 'too_large') => 'invalid_response',
            str_contains($message, 'cURL error 28') => 'timeout',
            preg_match('/cURL error (35|51|58|60|77|80|82|83|90|91)\b/', $message) === 1 => 'tls_error',
            default => 'unreachable',
        };
    }
}
