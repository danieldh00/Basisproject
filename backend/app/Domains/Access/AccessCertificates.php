<?php

namespace App\Domains\Access;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Public certificates of the Access team. The app container has no internet, so the scheduler (which has)
 * fetches them every minute into the shared cache, and the middleware only reads the cache.
 */
final class AccessCertificates
{
    private const string CACHE_KEY = 'access:certs';

    /** Kept for a day: an outage of the certs endpoint must not lock the owner out right away. */
    private const int TTL = 86400;

    /**
     * @return array<string, string> kid => PEM certificate; empty when never fetched
     */
    public function cached(): array
    {
        $certs = Cache::get(self::CACHE_KEY);
        if (! is_array($certs)) {
            return [];
        }

        return array_filter($certs, static fn (mixed $pem, mixed $kid): bool => is_string($kid) && is_string($pem), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @return int number of certificates stored
     */
    public function refresh(string $teamDomain): int
    {
        $response = Http::acceptJson()->timeout(10)->get('https://'.$teamDomain.'/cdn-cgi/access/certs');
        if (! $response->successful()) {
            throw new RuntimeException('Access certs request failed with HTTP '.$response->status().'.');
        }

        $certs = [];
        $list = $response->json('public_certs');
        foreach (is_array($list) ? $list : [] as $entry) {
            $kid = is_array($entry) ? ($entry['kid'] ?? null) : null;
            $pem = is_array($entry) ? ($entry['cert'] ?? null) : null;
            // @: openssl warns on garbage; an unparsable certificate is simply skipped.
            if (is_string($kid) && is_string($pem) && @openssl_x509_read($pem) !== false) {
                $certs[$kid] = $pem;
            }
        }
        if ($certs === []) {
            throw new RuntimeException('Access certs response contains no usable certificates.');
        }

        Cache::put(self::CACHE_KEY, $certs, self::TTL);

        return count($certs);
    }
}
