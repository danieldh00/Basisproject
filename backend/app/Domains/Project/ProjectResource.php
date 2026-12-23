<?php

namespace App\Domains\Project;

use App\Domains\Tag\TagLinks;

/**
 * The API shape of a project. Explicit fields only; times as ISO 8601 in UTC.
 * Expects a model loaded with Project::queryForApi() (task counts). Lists use collection(): tags in one query.
 */
final class ProjectResource
{
    /**
     * @return array{id: string, code: string, name: string, description: string|null, status: string, status_auto: bool, claude_may_approve: bool, priority: string, progress: int, manual_progress: int, progress_from_tasks: bool, tasks_done: int, tasks_doing: int, tasks_total: int, github_repo: string|null, github_synced_at: string|null, github_sync_attempted_at: string|null, github_sync_error: string|null, tags: list<array{id: string, name: string, color: string}>, archived_at: string|null, created_at: string, updated_at: string}
     */
    public static function make(Project $project): array
    {
        return self::shape($project, TagLinks::forProjects([$project->id])[$project->id] ?? []);
    }

    /**
     * Many projects with their tags in one extra query (no N+1).
     *
     * @param  iterable<Project>  $projects
     * @return list<array<string, mixed>>
     */
    public static function collection(iterable $projects): array
    {
        $list = [];
        foreach ($projects as $project) {
            $list[] = $project;
        }
        $tags = TagLinks::forProjects(array_map(fn (Project $project): string => $project->id, $list));

        return array_map(fn (Project $project): array => self::shape($project, $tags[$project->id] ?? []), $list);
    }

    /**
     * @param  list<array{id: string, name: string, color: string}>  $tags
     * @return array{id: string, code: string, name: string, description: string|null, status: string, status_auto: bool, claude_may_approve: bool, priority: string, progress: int, manual_progress: int, progress_from_tasks: bool, tasks_done: int, tasks_doing: int, tasks_total: int, github_repo: string|null, github_synced_at: string|null, github_sync_attempted_at: string|null, github_sync_error: string|null, tags: list<array{id: string, name: string, color: string}>, archived_at: string|null, created_at: string, updated_at: string}
     */
    private static function shape(Project $project, array $tags): array
    {
        return [
            'id' => $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'description' => $project->description,
            'status' => $project->status->value,
            'status_auto' => $project->status_auto,
            'claude_may_approve' => $project->claude_may_approve,
            'priority' => $project->priority->value,
            'progress' => $project->effectiveProgress(),
            'manual_progress' => $project->progress,
            'progress_from_tasks' => $project->tasks_count > 0,
            'tasks_done' => $project->tasks_done_count,
            'tasks_doing' => $project->tasks_doing_count,
            'tasks_total' => $project->tasks_count,
            'github_repo' => $project->github_repo,
            'github_synced_at' => $project->github_synced_at?->utc()->toIso8601ZuluString(),
            'github_sync_attempted_at' => $project->github_sync_attempted_at?->utc()->toIso8601ZuluString(),
            'github_sync_error' => $project->github_sync_error?->value,
            'tags' => $tags,
            'archived_at' => $project->archived_at?->utc()->toIso8601ZuluString(),
            'created_at' => $project->created_at->utc()->toIso8601ZuluString(),
            'updated_at' => $project->updated_at->utc()->toIso8601ZuluString(),
        ];
    }
}
