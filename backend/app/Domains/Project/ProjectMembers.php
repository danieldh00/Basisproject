<?php

namespace App\Domains\Project;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Which projects a member may see (ADR 0026). Other domains (Team, the member gate) use this service, never the
 * ProjectMember model. The owner sees every project and is never asked about here.
 */
final class ProjectMembers
{
    /**
     * Ids of the projects shared with the user, sorted.
     *
     * @return list<string>
     */
    public function projectIdsOf(string $userId): array
    {
        /** @var list<string> $ids */
        $ids = ProjectMember::query()->where('user_id', $userId)->orderBy('project_id')->pluck('project_id')->all();

        return $ids;
    }

    /**
     * Ids of the users the project is shared with (not the owner), for notifications about that project.
     *
     * @return list<string>
     */
    public function userIdsOf(string $projectId): array
    {
        /** @var list<string> $ids */
        $ids = ProjectMember::query()->where('project_id', $projectId)->orderBy('user_id')->pluck('user_id')->all();

        return $ids;
    }

    /**
     * Project ids per user for a list of users, in one query.
     *
     * @param  list<string>  $userIds
     * @return array<string, list<string>>
     */
    public function projectIdsByUser(array $userIds): array
    {
        $result = array_fill_keys($userIds, []);
        if ($userIds === []) {
            return $result;
        }
        $rows = ProjectMember::query()->select(['user_id', 'project_id'])->whereIn('user_id', $userIds)->orderBy('project_id')->get();
        foreach ($rows as $row) {
            $result[$row->user_id][] = $row->project_id;
        }

        return $result;
    }

    public function isMember(string $userId, string $projectId): bool
    {
        return ProjectMember::query()->where('user_id', $userId)->where('project_id', $projectId)->exists();
    }

    /**
     * Ids of the projects the user is tester of (ADR 0076), sorted. Only a member (UserRole) can use the mark; the
     * caller checks the role.
     *
     * @return list<string>
     */
    public function testerProjectIdsOf(string $userId): array
    {
        return $this->testerProjectIdsByUser([$userId])[$userId] ?? [];
    }

    /**
     * Tester project ids per user for a list of users, in one query.
     *
     * @param  list<string>  $userIds
     * @return array<string, list<string>>
     */
    public function testerProjectIdsByUser(array $userIds): array
    {
        $result = array_fill_keys($userIds, []);
        if ($userIds === []) {
            return $result;
        }
        $rows = ProjectMember::query()->select(['user_id', 'project_id'])->whereIn('user_id', $userIds)
            ->where('is_tester', true)->orderBy('project_id')->get();
        foreach ($rows as $row) {
            $result[$row->user_id][] = $row->project_id;
        }

        return $result;
    }

    /**
     * Ids of the testers of a project, for the "te testen" notification.
     *
     * @return list<string>
     */
    public function testerIdsOf(string $projectId): array
    {
        /** @var list<string> $ids */
        $ids = ProjectMember::query()->where('project_id', $projectId)->where('is_tester', true)->orderBy('user_id')->pluck('user_id')->all();

        return $ids;
    }

    public function isTester(string $userId, string $projectId): bool
    {
        return ProjectMember::query()->where('user_id', $userId)->where('project_id', $projectId)->where('is_tester', true)->exists();
    }

    /**
     * Makes the user tester of exactly $projectIds, within the projects shared with them; other ids are ignored.
     *
     * @param  list<string>  $projectIds
     * @return array{added: list<string>, removed: list<string>}
     */
    public function syncTester(string $userId, array $projectIds): array
    {
        return DB::transaction(function () use ($userId, $projectIds): array {
            $wanted = array_values(array_intersect($this->projectIdsOf($userId), $projectIds));
            $current = $this->testerProjectIdsOf($userId);
            $added = array_values(array_diff($wanted, $current));
            $removed = array_values(array_diff($current, $wanted));
            if ($removed !== []) {
                ProjectMember::query()->where('user_id', $userId)->whereIn('project_id', $removed)->update(['is_tester' => false]);
            }
            if ($added !== []) {
                ProjectMember::query()->where('user_id', $userId)->whereIn('project_id', $added)->update(['is_tester' => true]);
            }

            return ['added' => $added, 'removed' => $removed];
        });
    }

    /**
     * Replaces the user's projects by exactly $projectIds. Unknown project ids are ignored (the caller validated them).
     *
     * @param  list<string>  $projectIds
     * @return array{added: list<string>, removed: list<string>}
     */
    public function sync(string $userId, array $projectIds): array
    {
        return DB::transaction(function () use ($userId, $projectIds): array {
            /** @var list<string> $existing */
            $existing = Project::query()->whereIn('id', $projectIds)->pluck('id')->all();
            $wanted = array_values(array_unique($existing));
            $current = $this->projectIdsOf($userId);
            $added = array_values(array_diff($wanted, $current));
            $removed = array_values(array_diff($current, $wanted));

            if ($removed !== []) {
                ProjectMember::query()->where('user_id', $userId)->whereIn('project_id', $removed)->delete();
            }
            if ($added !== []) {
                // One insert; a concurrent identical request (double click) is ignored instead of hitting the unique index.
                $now = now();
                ProjectMember::query()->insertOrIgnore(array_map(static fn (string $projectId): array => [
                    'id' => (string) Str::uuid7(),
                    'user_id' => $userId,
                    'project_id' => $projectId,
                    'created_at' => $now,
                ], $added));
            }
            sort($added);
            sort($removed);

            return ['added' => $added, 'removed' => $removed];
        });
    }
}
