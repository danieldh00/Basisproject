<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Status "testing" (te testen) with test instructions and the approval of the reporter (ADR 0074).
 * - test_round counts how often the task was offered for testing; a verdict names the round it judged, so an approval
 *   never lands on a newer build than the one the person looked at.
 * - approved_by/approved_at exist together and only while the task is testing or done (CHECK).
 * Expand only, but the previous release cannot read a row with status "testing".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->string('test_url', 500)->nullable();
            $table->string('test_instructions', 2000)->nullable();
            $table->integer('test_round')->default(0);
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
        });
        DB::statement('ALTER TABLE project_tasks DROP CONSTRAINT project_tasks_status_check');
        DB::statement("ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_status_check CHECK (status IN ('accepted', 'question', 'building', 'pr_open', 'testing', 'done', 'rejected'))");
        DB::statement('ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_approval_pair_check CHECK ((approved_by IS NULL) = (approved_at IS NULL))');
        DB::statement("ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_approval_status_check CHECK (approved_at IS NULL OR status IN ('testing', 'done'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE project_tasks SET approved_by = NULL, approved_at = NULL, status = 'pr_open' WHERE status = 'testing'");
        DB::statement('ALTER TABLE project_tasks DROP CONSTRAINT project_tasks_approval_status_check');
        DB::statement('ALTER TABLE project_tasks DROP CONSTRAINT project_tasks_approval_pair_check');
        DB::statement('ALTER TABLE project_tasks DROP CONSTRAINT project_tasks_status_check');
        DB::statement("ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_status_check CHECK (status IN ('accepted', 'question', 'building', 'pr_open', 'done', 'rejected'))");
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['test_url', 'test_instructions', 'test_round', 'approved_at']);
        });
    }
};
