<?php

namespace App\Domains\RepoContext;

/**
 * Turns a repository's file list into what the snapshot keeps (ADR 0052). Pure functions, no GitHub: what is left out
 * (dependencies, build output, anything that looks like a secret) is decided here.
 */
final class RepoSnapshotBuilder
{
    /** Paths kept for searching. */
    public const int MAX_PATHS = 5000;

    /** Folders kept in the module map. */
    public const int MAX_MODULES = 300;

    /** Documentation files read per repository, each at most MAX_DOC_BYTES, together at most MAX_DOCS_BYTES. */
    public const int MAX_DOCS = 6;

    public const int MAX_DOC_BYTES = 40_000;

    public const int MAX_DOCS_BYTES = 100_000;

    /**
     * Feature files (docs/features/<name>.md, one per feature, so parallel PRs do not conflict): a safety limit on
     * the number (each one is a request) and on the total size. Hitting either marks the snapshot as truncated.
     */
    public const int MAX_FEATURES = 500;

    public const int MAX_FEATURES_BYTES = 300_000;

    /** Folders that say nothing about what the product does. */
    private const string NOISE = '#(^|/)(node_modules|vendor|dist|build|coverage|storage|bootstrap/cache|\.git|\.idea|\.vscode|\.cache|__pycache__|graphify-out)(/|$)#';

    /** File names and extensions that may hold secrets: never listed, never read. */
    private const string SECRET = '#(^|/)(\.env[^/]*|[^/]*\.(pem|key|p12|pfx|crt|kdbx)|id_(rsa|ed25519)[^/]*|[^/]*secret[^/]*|[^/]*credentials[^/]*|[^/]*\.sqlite3?)$#i';

    /** Text that makes a document unsafe to keep. */
    private const string SECRET_TEXT = '/-----BEGIN [A-Z ]*PRIVATE KEY-----|\bgh[pousr]_[A-Za-z0-9]{30,}|\bgithub_pat_[A-Za-z0-9_]{30,}|\bAKIA[0-9A-Z]{16}\b|\bxox[abprs]-[A-Za-z0-9-]{10,}|\bsk-[A-Za-z0-9]{32,}/';

    /** Documentation files worth reading, best first: where a repo says what exists and how it is built. */
    private const string DOC = '#^(docs/FEATURES\.md|docs/STAND\.md|README\.md|CLAUDE\.md|[^/]+/CLAUDE\.md|docs/ARCHITECTUUR\.md|docs/ARCHITECTURE\.md)$#';

    private const array DOC_ORDER = ['docs/FEATURES.md', 'docs/STAND.md', 'README.md', 'CLAUDE.md', 'docs/ARCHITECTUUR.md', 'docs/ARCHITECTURE.md'];

    /**
     * Paths worth keeping: no dependency or build folders, nothing that looks like a secret, no absurdly long names.
     *
     * @param  list<string>  $paths
     * @return list<string>
     */
    public static function keep(array $paths): array
    {
        $kept = array_values(array_filter($paths, static fn (string $path): bool => $path !== ''
            && strlen($path) <= 300
            && ! str_contains($path, "\n")
            && preg_match(self::NOISE, $path) !== 1
            && preg_match(self::SECRET, $path) !== 1));
        sort($kept);

        return array_slice($kept, 0, self::MAX_PATHS);
    }

    /**
     * Folders up to three levels deep with the number of files below them, biggest first when too many.
     *
     * @param  list<string>  $paths  already passed through keep()
     * @return list<array{path: string, files: int}>
     */
    public static function modules(array $paths): array
    {
        $counts = [];
        foreach ($paths as $path) {
            $parts = explode('/', $path);
            array_pop($parts);
            for ($depth = 1; $depth <= min(3, count($parts)); $depth++) {
                $folder = implode('/', array_slice($parts, 0, $depth));
                $counts[$folder] = ($counts[$folder] ?? 0) + 1;
            }
        }
        if (count($counts) > self::MAX_MODULES) {
            arsort($counts);
            $counts = array_slice($counts, 0, self::MAX_MODULES, true);
        }
        ksort($counts);
        $modules = [];
        foreach ($counts as $folder => $files) {
            $modules[] = ['path' => (string) $folder, 'files' => $files];
        }

        return $modules;
    }

    /**
     * Documentation files to read, in reading order, at most MAX_DOCS.
     *
     * @param  list<string>  $paths  already passed through keep()
     * @return list<string>
     */
    public static function docPaths(array $paths): array
    {
        $found = array_values(array_filter($paths, static fn (string $path): bool => preg_match(self::DOC, $path) === 1));
        usort($found, static function (string $left, string $right): int {
            $rankLeft = array_search($left, self::DOC_ORDER, true);
            $rankRight = array_search($right, self::DOC_ORDER, true);

            return [$rankLeft === false ? 99 : $rankLeft, $left] <=> [$rankRight === false ? 99 : $rankRight, $right];
        });

        return array_slice($found, 0, self::MAX_DOCS);
    }

    /**
     * One-file-per-feature documents (docs/features/<name>.md, not the README), in name order. The caller applies
     * MAX_FEATURES, so it can tell that files were left out.
     *
     * @param  list<string>  $paths  already passed through keep()
     * @return list<string>
     */
    public static function featurePaths(array $paths): array
    {
        $found = array_values(array_filter($paths, static fn (string $path): bool => preg_match('#^docs/features/(?!README\.md$)[^/]+\.md$#i', $path) === 1));

        return $found;
    }

    /**
     * ADR titles from file names like docs/adr/0043-skills-over-mcp.md: no file is read.
     *
     * @param  list<string>  $paths  already passed through keep()
     * @return list<array{path: string, number: int, title: string}>
     */
    public static function adrs(array $paths): array
    {
        $adrs = [];
        foreach ($paths as $path) {
            if (preg_match('#^docs/(?:adr|decisions)/(\d{3,4})-([^/]+)\.md$#', $path, $match) === 1) {
                $adrs[] = ['path' => $path, 'number' => (int) $match[1], 'title' => str_replace('-', ' ', $match[2])];
            }
        }
        usort($adrs, static fn (array $left, array $right): int => [$left['number'], $left['path']] <=> [$right['number'], $right['path']]);

        return $adrs;
    }

    /** Whether a document may be stored: no key or token pattern in it. */
    public static function safeText(string $text): bool
    {
        return preg_match(self::SECRET_TEXT, $text) !== 1 && mb_check_encoding($text, 'UTF-8');
    }
}
