<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\UserRole;
use App\Models\User;

/**
 * Looks up a member by id for the owner's actions. The owner's own account is never a target here: a 404, so the
 * owner cannot block or reset themselves from the screen (the CLI emergency brake stays for that).
 */
final class Members
{
    /** Columns of an account the user screen needs. */
    public const array COLUMNS = ['id', 'name', 'email', 'role', 'two_factor_confirmed_at', 'blocked_at', 'created_at', 'updated_at'];

    public static function find(string $id): User
    {
        return User::query()->select(self::COLUMNS)->where('role', '!=', UserRole::Owner)->findOrFail($id);
    }
}
