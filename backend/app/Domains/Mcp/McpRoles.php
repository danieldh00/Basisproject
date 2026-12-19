<?php

namespace App\Domains\Mcp;

use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Which tools a user sees on /mcp (ADR 0026, ADR 0028). Tools call these from shouldRegister(); laravel/mcp then leaves
 * an unregistered tool out of tools/list and refuses tools/call for it. The owner has every tool, a member only the
 * report tools of a reporter, a builder only the report tools of a builder. The data itself is filtered per project
 * again in the services.
 */
final class McpRoles
{
    public static function owner(): bool
    {
        return self::role() === UserRole::Owner;
    }

    /** Files reports and answers questions: the owner and members. */
    public static function reporter(): bool
    {
        return in_array(self::role(), [UserRole::Owner, UserRole::Member], true);
    }

    /** Picks up reports and changes their status: the owner and builders. */
    public static function builder(): bool
    {
        return in_array(self::role(), [UserRole::Owner, UserRole::Builder], true);
    }

    /** Reads reports and comments on them: every role. */
    public static function anyone(): bool
    {
        return self::role() !== null;
    }

    private static function role(): ?UserRole
    {
        $user = Auth::user();

        // A recipes account (ADR 0061) has no MCP access at all.
        return $user instanceof User && $user->blocked_at === null && $user->role !== UserRole::Recipes ? $user->role : null;
    }
}
