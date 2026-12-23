<?php

namespace App\Domains\Report;

use App\Domains\Project\ProjectMembers;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Tagging someone in a comment with @name (ADR 0088). Only the owner and the members of the task's project can be
 * tagged; a builder account has no mail or phone. The tag is plain text, so it works the same from the dashboard, the
 * app, a reply by mail and MCP. A person answers to their full name, and to their first name when nobody else in the
 * project shares it.
 */
final class ReportMentions
{
    public function __construct(private readonly ProjectMembers $members) {}

    /**
     * Everyone who can be tagged on tasks of this project, by name.
     *
     * @return Collection<int, User>
     */
    public function people(string $projectId): Collection
    {
        $memberIds = $this->members->userIdsOf($projectId);

        return User::query()->select(['id', 'name', 'role'])
            ->whereNull('blocked_at')->whereNull('deleted_at')
            ->where(static function (Builder $any) use ($memberIds): void {
                $any->where('role', UserRole::Owner->value)
                    ->orWhere(static fn (Builder $member) => $member->where('role', UserRole::Member->value)->whereIn('id', $memberIds));
            })
            ->orderBy('name')->orderBy('id')->get()->toBase();
    }

    /**
     * The people tagged in a text, each once.
     *
     * @param  Collection<int, User>  $people
     * @return list<string> user ids
     */
    public static function userIds(string $text, Collection $people): array
    {
        $handles = self::handles($people);
        $ids = [];
        foreach (self::matches($text, $handles) as $handle) {
            foreach ($handles[mb_strtolower($handle)] ?? [] as $id) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * The tags as they are written in a text ("@Anna"), each once, for the screen to highlight.
     *
     * @param  Collection<int, User>  $people
     * @return list<string>
     */
    public static function tags(string $text, Collection $people): array
    {
        return array_values(array_unique(array_map(static fn (string $handle): string => '@'.$handle, self::matches($text, self::handles($people)))));
    }

    /**
     * Lower-case handle => the ids of who answers to it. Two people with the same full name are both tagged.
     *
     * @param  Collection<int, User>  $people
     * @return array<string, list<string>>
     */
    private static function handles(Collection $people): array
    {
        $full = [];
        $first = [];
        foreach ($people as $person) {
            $name = mb_strtolower(trim($person->name));
            if ($name === '') {
                continue;
            }
            $full[$name][] = $person->id;
            $first[explode(' ', $name)[0]][] = $person->id;
        }
        foreach ($first as $name => $ids) {
            if (count($ids) === 1 && ! isset($full[$name])) {
                $full[$name] = $ids;
            }
        }

        return $full;
    }

    /**
     * @param  array<string, list<string>>  $handles
     * @return list<string> the handles as written, without the @
     */
    private static function matches(string $text, array $handles): array
    {
        if ($handles === [] || ! str_contains($text, '@')) {
            return [];
        }
        // PHP turns a numeric name into an int key.
        $names = array_map(strval(...), array_keys($handles));
        // Longest first: "@Anna de Vries" is not read as "@Anna".
        usort($names, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $pattern = implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $names));
        // Not inside a mail address or a longer word.
        preg_match_all('/(?<![\p{L}\p{N}_.@])@('.$pattern.')(?![\p{L}\p{N}_])/iu', $text, $found);

        return $found[1];
    }
}
