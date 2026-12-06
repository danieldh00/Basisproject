<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tasks per project (P1b, ADR 0016). A project's progress is done/total once it has tasks.
 * Tasks may be hard deleted (unlike projects). github_issue_number links a task to an issue of the project's
 * repository (P1d); null for tasks made in the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('title', 500);
            $table->timestampTz('done_at')->nullable();
            $table->integer('position')->default(0);
            $table->integer('github_issue_number')->nullable();
            $table->timestampsTz();

            $table->index(['project_id', 'position']);
            $table->unique(['project_id', 'github_issue_number']);
        });

        DB::statement('ALTER TABLE project_tasks ADD CONSTRAINT project_tasks_issue_number_check CHECK (github_issue_number > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('project_tasks');
    }
};
