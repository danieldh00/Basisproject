<?php

namespace App\Domains\Project;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reads the conversation of a task for the MCP task tools (ADR 0037). Since ADR 0057 every task has the same
 * conversation as a report (`report_comments`); writing a line goes through the report service (Reports::comment).
 */
final class TaskComments
{
    /** How many lines one answer holds; the newest are kept. */
    public const int LIST_LIMIT = 100;

    /**
     * The newest lines of a task's conversation, oldest first, with the author's name. A line is a comment, a status
     * change or a mockup choice (`kind`).
     *
     * @return list<array{id: string, kind: string, author: string|null, via: string|null, body: string, created_at: string}>
     */
    public function listOf(string $taskId, int $limit = self::LIST_LIMIT): array
    {
        $rows = DB::table('report_comments as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->select(['c.id', 'c.kind', 'c.body', 'c.via', 'c.created_at', 'u.name as author'])
            ->where('c.report_id', $taskId)
            ->orderByDesc('c.created_at')
            ->orderByDesc('c.id')
            ->limit($limit)
            ->get();

        $lines = [];
        foreach ($rows->reverse() as $row) {
            /** @var object{id: string, kind: string, body: string, via: string|null, created_at: string, author: string|null} $row */
            $lines[] = [
                'id' => $row->id,
                'kind' => $row->kind,
                'author' => $row->author,
                'via' => $row->via,
                'body' => $row->body,
                'created_at' => CarbonImmutable::parse($row->created_at)->utc()->toIso8601ZuluString(),
            ];
        }

        return $lines;
    }
}
