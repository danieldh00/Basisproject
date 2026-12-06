<?php

namespace App\Domains\Access;

final class AccessConfig
{
    /** Both set and the team domain looks like <team>.cloudflareaccess.com. */
    public static function valid(string $teamDomain, string $audience): bool
    {
        return $audience !== '' && preg_match('/^[a-z0-9-]+\.cloudflareaccess\.com$/', $teamDomain) === 1;
    }
}
