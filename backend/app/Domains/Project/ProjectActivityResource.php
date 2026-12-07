<?php

namespace App\Domains\Project;

/**
 * The API shape of a project's GitHub activity (ADR 0022). Explicit fields only; times as ISO 8601 in UTC.
 * `summary` is the short form for the board (no lists), `make` the full form for the side panel.
 */
final class ProjectActivityResource
{
    /**
     * @return array{project_id: string, github_repo: string, ci_state: string|null, open_pulls: int|null, release_tag: string|null, commits_since_release: int|null, unavailable: list<string>, error: string|null, fetched_at: string|null}
     */
    public static function summary(ProjectGithubActivity $activity): array
    {
        return [
            'project_id' => $activity->project_id,
            'github_repo' => $activity->github_repo,
            'ci_state' => $activity->ci_state,
            'open_pulls' => $activity->open_pulls,
            'release_tag' => $activity->release_tag,
            'commits_since_release' => $activity->commits_since_release,
            'unavailable' => $activity->unavailable,
            'error' => $activity->error?->value,
            'fetched_at' => $activity->fetched_at?->utc()->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function make(ProjectGithubActivity $activity): array
    {
        return [
            ...self::summary($activity),
            'default_branch' => $activity->default_branch,
            'ci_url' => $activity->ci_url,
            'ci_at' => $activity->ci_at?->utc()->toIso8601ZuluString(),
            'pulls' => $activity->pulls ?? [],
            'commits' => $activity->commits ?? [],
            'release_url' => $activity->release_url,
            'release_at' => $activity->release_at?->utc()->toIso8601ZuluString(),
            'attempted_at' => $activity->attempted_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
