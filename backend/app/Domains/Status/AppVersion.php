<?php

namespace App\Domains\Status;

use App\Domains\Mcp\DashboardServer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Laravel\Mcp\Server\Attributes\Version;
use ReflectionClass;

/**
 * What the owner sees under Instellingen → Versie (ADR 0044): the installed version, the version of the MCP server and
 * the latest available one. The latest version is read from GitHub by the queue (the app container has no egress) and
 * kept in the cache; this class only reads it.
 *
 * Two channels: an image built from a release carries its semver (`1.4.2`), compared with the latest GitHub release;
 * a build from master (the test stack) carries `0.0.0-<12 characters of the commit>`, compared with the head of master.
 */
final class AppVersion
{
    public const string CACHE_KEY = 'app:latest-version';

    public const string RELEASE = 'release';

    public const string MASTER = 'master';

    public const string UNKNOWN = 'unknown';

    /** The installed version as the image was built (APP_VERSION). */
    public static function installed(): string
    {
        return config()->string('app.version');
    }

    /** The commit a master build was made from (12 characters), or null for a release build. */
    public static function commit(): ?string
    {
        return preg_match('/^0\.0\.0-([0-9a-f]{12})$/', self::installed(), $match) === 1 ? $match[1] : null;
    }

    /** release, master or unknown (a local build without a version). */
    public static function channel(): string
    {
        if (self::commit() !== null) {
            return self::MASTER;
        }

        return preg_match('/^\d+\.\d+\.\d+$/', self::installed()) === 1 && self::installed() !== '0.0.0' ? self::RELEASE : self::UNKNOWN;
    }

    /**
     * Whether the stack on the server (ops/compose.yaml: PostgreSQL, cloudflared, mounts) is another one than this version
     * was tested with. Images of the app install themselves, that file only with server task 0003. Null outside an image.
     */
    public static function stackOutdated(): ?bool
    {
        $shipped = config()->string('app.stack.shipped');
        $server = config()->string('app.stack.server');
        if (! is_file($shipped)) {
            return null;
        }

        // A stack from before this check does not show its file to the app, so it is older for sure.
        return ! is_file($server) || File::hash($shipped, 'sha256') !== File::hash($server, 'sha256');
    }

    /** The version of the MCP server, read from its attribute so there is one source. */
    public static function mcp(): string
    {
        $attributes = (new ReflectionClass(DashboardServer::class))->getAttributes(Version::class);
        $version = $attributes === [] ? null : $attributes[0]->newInstance()->value;

        return is_string($version) ? $version : 'onbekend';
    }

    /**
     * What the last check found, or null when there was none yet.
     *
     * @return array{release: array{tag: string, url: string, at: string}|null, head: array{sha: string, url: string, at: string}|null, checked_at: string, error: string|null}|null
     */
    public static function latest(): ?array
    {
        $latest = Cache::get(self::CACHE_KEY);
        if (! is_array($latest) || ! isset($latest['checked_at'])) {
            return null;
        }

        /** @var array{release: array{tag: string, url: string, at: string}|null, head: array{sha: string, url: string, at: string}|null, checked_at: string, error: string|null} $latest */
        return $latest;
    }

    /**
     * Whether a newer version exists; null when that cannot be said (no check yet, or an unknown channel).
     *
     * @param  array{release: array{tag: string}|null, head: array{sha: string}|null}|null  $latest
     */
    public static function updateAvailable(?array $latest): ?bool
    {
        if ($latest === null) {
            return null;
        }
        $commit = self::commit();
        if ($commit !== null) {
            $head = $latest['head']['sha'] ?? null;

            return is_string($head) ? ! str_starts_with($head, $commit) : null;
        }
        $tag = $latest['release']['tag'] ?? null;
        if (self::channel() !== self::RELEASE || ! is_string($tag)) {
            return null;
        }

        return version_compare(self::installed(), ltrim($tag, 'v'), '<');
    }
}
