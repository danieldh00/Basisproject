<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finished tasks leave the board (ADR 0039): project_tasks.archived_at is set by hand ("Archiveren") or by the hourly
 * job 24 hours after a task was done. Only a done task can be archived; reopening it clears archived_at.
 * The board reads (project_id, archived_at), so that pair gets an index.
 * Expand only: the previous release ignores the new column (it would show archived tasks again, nothing breaks).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->timestampTz('archived_at')->nullable();
            $table->index(['project_id', 'archived_at']);
        });
        DB::statement('ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_archived_done_check CHECK (archived_at IS NULL OR done_at IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'archived_at']);
            $table->dropColumn('archived_at');
        });
    }
};
