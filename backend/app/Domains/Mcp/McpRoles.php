<?php

namespace App\Domains\Mcp;

use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Which tools a user sees on /mcp (ADR 0026, ADR 0028). Tools call these from shouldRegister(); laravel/mcp then leaves
 * an unregistered tool out of tools/list and refuses tools/call for it. The owner has every tool, a member only the
 * report tools of a reporter, a builder only the report tools of a builder, a recipes account only the recipe and wine
 * tools (ADR 0069). The data itself is filtered per project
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

    /** Reads reports and comments on them: every role except a recipes account. */
    public static function anyone(): bool
    {
        $role = self::role();

        return $role !== null && $role !== UserRole::Recipes;
    }

    /** Every active account, whatever its role; for tools that filter what they show by role themselves (get-skill). */
    public static function active(): bool
    {
        return self::role() !== null;
    }

    /** Recipes and the wine cellar (ADR 0069): the owner and recipes accounts, each on their own data. */
    public static function cook(): bool
    {
        return in_array(self::role(), [UserRole::Owner, UserRole::Recipes], true);
    }

    private static function role(): ?UserRole
    {
        $user = Auth::user();

        return $user instanceof User && $user->blocked_at === null ? $user->role : null;
    }
}
