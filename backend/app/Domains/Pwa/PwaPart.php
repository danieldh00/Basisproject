<?php

namespace App\Domains\Pwa;

use App\Domains\Team\UserRole;

/**
 * The parts of the mobile app under /pwa (ADR 0053). Each part can be switched off and linked to roles. "More"
 * (account, install tip, sign-out) is not a part: it is always there while the app is on.
 */
enum PwaPart: string
{
    case Start = 'start';
    case Projects = 'projects';
    case Reports = 'reports';
    case Capture = 'capture';
    case Recipes = 'recipes';
    case Lists = 'lists';
    case Push = 'push';

    /**
     * Roles that may use the part until the owner changes it. A builder never gets the app (its work goes over MCP).
     *
     * @return list<string>
     */
    public function defaultRoles(): array
    {
        return match ($this) {
            self::Capture, self::Recipes => [UserRole::Owner->value],
            default => [UserRole::Owner->value, UserRole::Member->value],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $part): string => $part->value, self::cases());
    }
}
