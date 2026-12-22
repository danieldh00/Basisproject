<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\UserRole;
use App\Models\User;

/**
 * The fields of an account the owner's user screen shows (ADR 0026). Never the password or 2FA secrets.
 */
final class UserResource
{
    /**
     * @param  list<string>  $projectIds
     * @param  list<string>  $testerProjectIds  the projects the member is tester of (ADR 0076)
     * @return array<string, mixed>
     */
    public static function make(User $user, array $projectIds, array $testerProjectIds): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
            'blocked_at' => $user->blocked_at?->utc()->toIso8601ZuluString(),
            'project_ids' => $user->isOwner() ? [] : $projectIds,
            'tester_project_ids' => $user->role === UserRole::Member ? $testerProjectIds : [],
            'created_at' => $user->created_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
