<?php

namespace App\Domains\Github;

/**
 * The read permissions the dashboard asks of its GitHub App (ADR 0021, 0022). An app created before a permission was
 * added keeps its old set until the owner adds it in the app's settings and accepts it on the installation; the
 * Koppelingen screen shows which ones are missing and links to both steps.
 */
final class GithubPermissions
{
    /** Permission name => why the dashboard needs it (shown in the app, Dutch). */
    public const array REQUIRED = [
        'metadata' => 'repository-gegevens',
        'issues' => 'issues als taken',
        'contents' => 'commits en releases',
        'pull_requests' => 'open pull requests',
        'actions' => 'CI-status',
    ];

    /**
     * The manifest's default_permissions: read on everything required.
     *
     * @return array<string, string>
     */
    public static function manifest(): array
    {
        return array_fill_keys(array_keys(self::REQUIRED), 'read');
    }

    /**
     * Sanitises GitHub's permissions object to name => level, known names only. Null when the answer has no
     * permissions object: unknown, not "nothing granted".
     *
     * @return array<string, string>|null
     */
    public static function clean(mixed $permissions): ?array
    {
        if (! is_array($permissions) || ($permissions !== [] && array_is_list($permissions))) {
            return null;
        }
        $clean = [];
        foreach (self::REQUIRED as $name => $_) {
            $level = $permissions[$name] ?? null;
            if (in_array($level, ['read', 'write', 'admin'], true)) {
                $clean[$name] = $level;
            }
        }

        return $clean;
    }

    /**
     * Required permissions the installation does not have.
     *
     * @param  array<string, string>  $granted
     * @return list<string>
     */
    public static function missing(array $granted): array
    {
        return array_values(array_filter(array_keys(self::REQUIRED), fn (string $name): bool => ! isset($granted[$name])));
    }
}
