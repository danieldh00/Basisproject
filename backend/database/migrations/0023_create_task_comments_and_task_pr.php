<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Builders work on ordinary tasks too (ADR 0037), not only on reports.
 * - project_task_comments: a short conversation per task (a builder's question, the owner's answer). `via` tells
 *   whether a line came from a Claude over MCP or from the dashboard. Deleting a task deletes its comments; a deleted
 *   user keeps their lines (users are soft deleted, the foreign key only guards a hard delete).
 * - project_tasks.pr_number / pr_url: the pull request that builds the task, shown on its card.
 * - project_tasks.comment_count: kept in the same transaction as a new comment, so the card shows the number without a
 *   count per task on every list.
 * Expand only: the previous release ignores the new table and columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_task_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('task_id')->constrained('project_tasks')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->string('via', 10);
            $table->timestampTz('created_at');

            $table->index(['task_id', 'created_at']);
        });
        DB::statement("ALTER TABLE project_task_comments ADD CONSTRAINT project_task_comments_via_check CHECK (via IN ('dashboard', 'mcp'))");
        DB::statement('ALTER TABLE project_task_comments ADD CONSTRAINT project_task_comments_body_check CHECK (char_length(body) BETWEEN 1 AND 5000)');

        Schema::table('project_tasks', function (Blueprint $table) {
            $table->integer('pr_number')->nullable();
            $table->string('pr_url', 300)->nullable();
            $table->integer('comment_count')->default(0);
        });
        DB::statement('ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_pr_number_check CHECK (pr_number > 0)');
        DB::statement('ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_comment_count_check CHECK (comment_count >= 0)');
    }

    public function down(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropColumn(['pr_number', 'pr_url', 'comment_count']);
        });
        Schema::dropIfExists('project_task_comments');
    }
};
