<?php

namespace App\Domains\Team\Http;

use App\Domains\Project\ProjectMembers;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * All accounts, the owner first, then members by name. Deleted accounts (ADR 0034) are left out.
 */
final class ListUsersController
{
    /** A handful of accounts at most; the cap keeps the query bounded. */
    private const int LIMIT = 200;

    public function __invoke(ProjectMembers $members): JsonResponse
    {
        $users = User::query()->select(Members::COLUMNS)
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN role = 'owner' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get();
        /** @var list<string> $ids */
        $ids = $users->pluck('id')->all();
        $projects = $members->projectIdsByUser($ids);
        $testing = $members->testerProjectIdsByUser($ids);

        return new JsonResponse(['data' => $users->map(fn (User $user) => UserResource::make($user, $projects[$user->id] ?? [], $testing[$user->id] ?? []))->values()->all()]);
    }
}
