<?php

namespace App\Domains\Project;

use Illuminate\Support\Facades\DB;

/**
 * What happens to the issue tasks of a project when its repository is changed or cleared (ADR 0089): a task somebody
 * worked on here (a comment or status line, an image or a linked PR) becomes an ordinary task that names its old issue;
 * a bare copy of an issue is removed, because GitHub still has it.
 */
final class GithubTaskRelease
{
    /**
     * Call it inside a transaction that holds the project row.
     *
     * @return array{kept: int, removed: int}
     */
    public static function from(string $projectId, string $repository): array
    {
        $kept = DB::update(
            <<<'SQL'
                UPDATE project_tasks t
                SET description = left(concat_ws(E'\n\n', nullif(t.description, ''), 'GitHub-issue ' || ?::text || '#' || t.github_issue_number), 10000),
                    github_issue_number = NULL,
                    updated_at = ?
                WHERE t.project_id = ? AND t.github_issue_number IS NOT NULL
                  AND (t.pr_number IS NOT NULL
                    OR EXISTS (SELECT 1 FROM report_comments c WHERE c.report_id = t.id)
                    OR EXISTS (SELECT 1 FROM report_attachments a WHERE a.report_id = t.id))
                SQL,
            [$repository, now(), $projectId],
        );
        $removed = DB::table('project_tasks')->where('project_id', $projectId)->whereNotNull('github_issue_number')->delete();

        return ['kept' => $kept, 'removed' => $removed];
    }
}
