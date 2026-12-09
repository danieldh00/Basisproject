<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reports as cards on the task board (ADR 0033).
 * - project_tasks.report_id: the task that shows a report on its project's board; one task per report. The task's
 *   status follows the report, so it is managed like a GitHub issue task. Deleting a report deletes its card.
 * - report_comments.via: where a line of the conversation came from, `mcp` (a Claude through the AI connection) or
 *   `dashboard`. Null = unknown.
 * Backfill: every existing report gets its card (status from the report), and an existing line gets `mcp` when the
 * audit log holds an MCP report write on the same report by the same user within ten seconds (every report tool writes
 * one right after its transaction). Expand only: the previous release ignores both columns and the extra tasks are
 * ordinary tasks to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->foreignUuid('report_id')->nullable()->unique()->constrained('reports')->cascadeOnDelete();
        });
        Schema::table('report_comments', function (Blueprint $table) {
            $table->string('via', 10)->nullable();
        });
        DB::statement("ALTER TABLE report_comments ADD CONSTRAINT report_comments_via_check CHECK (via IN ('dashboard', 'mcp'))");

        // Same rule as ProjectWork::addReportCard(): a full board (500 tasks, Task::MAX_PER_PROJECT at the time of
        // writing) gets no more cards; those reports stay reachable through the inbox.
        DB::statement(<<<'SQL'
            INSERT INTO project_tasks (id, project_id, report_id, title, stage, done_at, position, created_at, updated_at)
            SELECT gen_random_uuid(), n.project_id, n.id, n.title, n.stage, n.done_at, n.base + n.rank, n.created_at, now()
            FROM (
                SELECT r.project_id, r.id, r.created_at,
                       'TAK-' || lpad(r.number::text, 4, '0') || ' · ' || r.title AS title,
                       CASE r.status WHEN 'question' THEN 'waiting' WHEN 'building' THEN 'doing' WHEN 'pr_open' THEN 'doing' ELSE 'todo' END AS stage,
                       CASE WHEN r.status IN ('done', 'rejected') THEN r.updated_at END AS done_at,
                       COALESCE((SELECT max(t.position) FROM project_tasks t WHERE t.project_id = r.project_id), -1) AS base,
                       (SELECT count(*) FROM project_tasks t WHERE t.project_id = r.project_id) AS existing,
                       row_number() OVER (PARTITION BY r.project_id ORDER BY r.number) AS rank
                FROM reports r
                WHERE NOT EXISTS (SELECT 1 FROM project_tasks t WHERE t.report_id = r.id)
            ) AS n
            WHERE n.existing + n.rank <= 500
            SQL);

        DB::statement(<<<'SQL'
            UPDATE report_comments AS c SET via = 'mcp'
            WHERE c.user_id IS NOT NULL AND EXISTS (
                SELECT 1 FROM audit_log AS a
                WHERE a.event LIKE 'mcp.report\_%'
                  AND a.user_id = c.user_id
                  AND a.context ->> 'report' = c.report_id::text
                  AND a.occurred_at BETWEEN c.created_at AND c.created_at + interval '10 seconds'
            )
            SQL);
    }

    public function down(): void
    {
        Schema::table('report_comments', function (Blueprint $table) {
            $table->dropColumn('via');
        });
        DB::table('project_tasks')->whereNotNull('report_id')->delete();
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('report_id');
        });
    }
};
