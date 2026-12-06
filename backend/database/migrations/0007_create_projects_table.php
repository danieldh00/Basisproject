<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Projects (P1, ADR 0014). The readable code PRJ-0001 comes from `number`, an identity column the database
 * fills: never reused, never set by the app. Archived via archived_at; no hard deletes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('number')->generatedAs()->always()->unique();
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->string('status', 16)->default('planned')->index();
            $table->string('priority', 8)->default('normal');
            $table->smallInteger('progress')->default(0);
            $table->timestampTz('archived_at')->nullable()->index();
            $table->timestampsTz();
        });

        // The enums in app/Domains/Project are the source; these constraints keep raw SQL honest too.
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_status_check CHECK (status IN ('planned', 'active', 'on_hold', 'done'))");
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_priority_check CHECK (priority IN ('low', 'normal', 'high'))");
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_progress_check CHECK (progress BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_description_length_check CHECK (char_length(description) <= 10000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
