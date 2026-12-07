<?php

namespace App\Domains\Idea;

use App\Domains\Project\ProjectLinks;
use App\Domains\Tag\TagLinks;

/**
 * The API shape of an idea. Explicit fields only; times as ISO 8601 in UTC.
 */
final class IdeaResource
{
    /**
     * @return array{id: string, code: string, title: string, description: string|null, status: string, project: array{id: string, code: string, name: string}|null, tags: list<array{id: string, name: string, color: string}>, converted_at: string|null, archived_at: string|null, created_at: string, updated_at: string}
     */
    public static function make(Idea $idea): array
    {
        return self::shape(
            $idea,
            $idea->project_id === null ? [] : ProjectLinks::summaries([$idea->project_id]),
            TagLinks::forIdeas([$idea->id]),
        );
    }

    /**
     * Many ideas with their linked projects and tags in two extra queries (no N+1).
     *
     * @param  iterable<Idea>  $ideas
     * @return list<array<string, mixed>>
     */
    public static function collection(iterable $ideas): array
    {
        $list = [];
        $projectIds = [];
        foreach ($ideas as $idea) {
            $list[] = $idea;
            if ($idea->project_id !== null) {
                $projectIds[] = $idea->project_id;
            }
        }
        $projects = ProjectLinks::summaries($projectIds);
        $tags = TagLinks::forIdeas(array_map(fn (Idea $idea): string => $idea->id, $list));

        return array_map(fn (Idea $idea): array => self::shape($idea, $projects, $tags), $list);
    }

    /**
     * @param  array<string, array{id: string, code: string, name: string}>  $projects
     * @param  array<string, list<array{id: string, name: string, color: string}>>  $tags
     * @return array{id: string, code: string, title: string, description: string|null, status: string, project: array{id: string, code: string, name: string}|null, tags: list<array{id: string, name: string, color: string}>, converted_at: string|null, archived_at: string|null, created_at: string, updated_at: string}
     */
    private static function shape(Idea $idea, array $projects, array $tags): array
    {
        return [
            'id' => $idea->id,
            'code' => $idea->code,
            'title' => $idea->title,
            'description' => $idea->description,
            'status' => $idea->status->value,
            'project' => $idea->project_id === null ? null : ($projects[$idea->project_id] ?? null),
            'tags' => $tags[$idea->id] ?? [],
            'converted_at' => $idea->converted_at?->utc()->toIso8601ZuluString(),
            'archived_at' => $idea->archived_at?->utc()->toIso8601ZuluString(),
            'created_at' => $idea->created_at->utc()->toIso8601ZuluString(),
            'updated_at' => $idea->updated_at->utc()->toIso8601ZuluString(),
        ];
    }
}
