<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 2 of merging reports and tasks (ADR 0057): every task gets what a report has.
 * - `status` is filled for the ordinary tasks (done → klaar, wacht → vraag open, bezig → in bouw, otherwise akkoord) and
 *   becomes required with default 'accepted', so `report_id` (generated from it) is now the id of every task;
 * - a task without reporter may be done without a version;
 * - the conversation tables become one: the lines of project_task_comments move to report_comments (same ids), the
 *   card's comment_count counts the comment lines of that table;
 * - `body` merges into `description` (one text per task, up to 10000 characters), the column `body` goes.
 * Not reversible: the previous release cannot read the merged tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        // First: a task without reporter may be done without a version, so the backfill below passes.
        DB::statement('ALTER TABLE project_tasks DROP CONSTRAINT project_tasks_done_version_check');
        DB::statement("ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_done_version_check CHECK (status IS DISTINCT FROM 'done' OR version IS NOT NULL OR reporter_id IS NULL)");

        DB::statement(<<<'SQL'
            UPDATE project_tasks SET status = CASE
                WHEN done_at IS NOT NULL THEN 'done'
                WHEN stage = 'waiting' THEN 'question'
                WHEN stage = 'doing' THEN 'building'
                ELSE 'accepted' END
            WHERE status IS NULL
            SQL);
        DB::statement("ALTER TABLE project_tasks ALTER COLUMN status SET DEFAULT 'accepted'");
        DB::statement('ALTER TABLE project_tasks ALTER COLUMN status SET NOT NULL');

        // One text per task: the report body becomes the description.
        DB::statement('UPDATE project_tasks SET description = body WHERE body IS NOT NULL');
        DB::statement('ALTER TABLE project_tasks DROP CONSTRAINT project_tasks_description_length_check');
        DB::statement('ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_description_length_check CHECK (char_length(description) <= 10000)');
        DB::statement('ALTER TABLE project_tasks DROP COLUMN body');

        // One conversation per task.
        DB::statement(<<<'SQL'
            INSERT INTO report_comments (id, report_id, user_id, kind, body, via, created_at)
            SELECT id, task_id, user_id, 'comment', body, via, created_at FROM project_task_comments
            SQL);
        DB::statement(<<<'SQL'
            UPDATE project_tasks AS t SET comment_count = c.total
            FROM (SELECT report_id, count(*) AS total FROM report_comments WHERE kind = 'comment' GROUP BY report_id) AS c
            WHERE c.report_id = t.id
            SQL);
        Schema::drop('project_task_comments');
    }

    public function down(): void
    {
        throw new RuntimeException('Migration 0036 merges the task conversation into the report conversation and cannot be reversed.');
    }
};
