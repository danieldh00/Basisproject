<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The task board per project (ADR 0029).
 * - Sections: named groups such as "Woning" with their own order. A task without a section has section_id null.
 *   Deleting a section keeps its tasks (section_id becomes null). Names are unique per project regardless of case.
 * - stage: where an open task stands (todo, doing, waiting), independent of the project status. Done stays
 *   done_at, so the GitHub sync and set-task-done keep working unchanged; the API shows status "done" then.
 * - description: an optional body under the task's title on its card.
 * Expand only: existing tasks get stage 'todo' and no description, older code ignores both columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_task_sections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name', 100);
            $table->integer('position')->default(0);
            $table->timestampsTz();

            $table->index(['project_id', 'position']);
        });
        DB::statement('CREATE UNIQUE INDEX project_task_sections_name_unique ON project_task_sections (project_id, lower(name))');

        Schema::table('project_tasks', function (Blueprint $table) {
            $table->foreignUuid('section_id')->nullable()->after('project_id')->constrained('project_task_sections')->nullOnDelete();
            $table->index('section_id');
            $table->string('stage', 10)->default('todo');
            $table->text('description')->nullable();
        });
        DB::statement("ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_stage_check CHECK (stage IN ('todo', 'doing', 'waiting'))");
        DB::statement('ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_description_length_check CHECK (char_length(description) <= 5000)');
    }

    public function down(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropColumn(['stage', 'description']);
            $table->dropConstrainedForeignId('section_id');
        });
        Schema::dropIfExists('project_task_sections');
    }
};
