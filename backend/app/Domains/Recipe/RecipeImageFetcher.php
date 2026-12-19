<?php

namespace App\Domains\Recipe;

use App\Domains\Report\ReportImage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Downloads the photo of a recipe from a link and returns a clean copy (ADR 0061). Runs in the queue worker only (the
 * app container has no outgoing network). The link must be https on the default port and every hop of a redirect is
 * checked again; the host must resolve to public addresses only and the request goes to that address (curl `resolve`).
 * The size is capped while downloading, and the bytes are decoded and re-encoded by ReportImage (type from the bytes,
 * bounded dimensions, no metadata), so nothing the other side sends is stored as it came.
 */
final class RecipeImageFetcher
{
    private const int MAX_REDIRECTS = 3;

    /**
     * @return array{mime: string, width: int, height: int, size: int, content: string}|string a clean image (content is
     *                                                                                         base64) or an error code
     *
     * @throws ConnectionException on a temporary problem (the job retries)
     */
    public function fetch(string $url): array|string
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $parts = parse_url($url);
            if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || ($parts['port'] ?? 443) !== 443) {
                return 'blocked_url';
            }
            $address = PublicHost::address($parts['host']);
            if ($address === null) {
                return 'blocked_host';
            }
            // Guzzle 8 manages the progress callback itself (CURLOPT_PROGRESSFUNCTION in the "curl" option is refused with an
            // InvalidArgumentException): the "progress" request option aborts the download when it returns true.
            $tooLarge = false;
            try {
                $response = Http::withHeaders(['Accept' => 'image/jpeg,image/png,image/webp', 'User-Agent' => 'Mozilla/5.0 (compatible; RecipeImageFetcher)'])
                    ->withOptions([
                        'allow_redirects' => false,
                        'curl' => [CURLOPT_RESOLVE => [$parts['host'].':443:'.(str_contains($address, ':') ? '['.$address.']' : $address)]],
                        'progress' => static function (int $downloadTotal, int $downloaded) use (&$tooLarge): bool {
                            $tooLarge = $tooLarge || $downloadTotal > ReportImage::MAX_BYTES || $downloaded > ReportImage::MAX_BYTES;

                            return $tooLarge;
                        },
                    ])
                    ->connectTimeout(5)->timeout(20)->get($url);
            } catch (Throwable $e) {
                // Stopped by our own size cap: a permanent answer, not a failure to retry.
                if ($tooLarge) {
                    return 'too_large';
                }

                throw $e;
            }

            if ($response->redirect()) {
                $location = $response->header('Location');
                if ($location === '') {
                    return 'download';
                }
                $url = self::absolute($url, $location);

                continue;
            }
            if ($response->serverError()) {
                throw new ConnectionException('Image host answered '.$response->status());
            }
            if (! $response->successful()) {
                return 'download';
            }
            $body = $response->body();
            if (strlen($body) > ReportImage::MAX_BYTES) {
                return 'too_large';
            }
            $image = ReportImage::fromBase64(base64_encode($body));

            return is_string($image) ? match ($image) {
                'image_too_large' => 'too_large',
                'image_type' => 'not_image',
                'image_dimensions' => 'dimensions',
                default => 'not_image',
            } : $image;
        }

        return 'download';
    }

    private static function absolute(string $base, string $location): string
    {
        if (parse_url($location, PHP_URL_SCHEME) !== null) {
            return $location;
        }
        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
        if (str_starts_with($location, '//')) {
            return ($parts['scheme'] ?? 'https').':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        return $origin.rtrim(dirname($parts['path'] ?? '/'), '/').'/'.$location;
    }
}
