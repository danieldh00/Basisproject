<?php

namespace App\Domains\RepoContext;

/**
 * What the project panel shows about the repository snapshot (ADR 0052): when it was read, how many features it has
 * and whether it is cut off. No document text; the endpoint selects only the light columns.
 */
final class RepoSnapshotResource
{
    /** The columns this needs; the documents stay in the database. */
    public const array COLUMNS = ['id', 'project_id', 'github_repo', 'tree_sha', 'feature_count', 'truncated', 'truncated_reason', 'error', 'fetched_at'];

    /**
     * @return array{feature_count: int|null, truncated: bool, truncated_reason: string|null, error: string|null, fetched_at: string|null}|null
     */
    public static function make(?ProjectRepoSnapshot $snapshot): ?array
    {
        if ($snapshot === null || $snapshot->tree_sha === null) {
            return null;
        }

        return [
            'feature_count' => $snapshot->feature_count,
            'truncated' => $snapshot->truncated,
            'truncated_reason' => $snapshot->truncated_reason,
            'error' => $snapshot->error?->value,
            'fetched_at' => $snapshot->fetched_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
