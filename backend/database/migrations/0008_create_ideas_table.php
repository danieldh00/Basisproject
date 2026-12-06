<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ideas (P2, ADR 0015). The readable code IDE-0001 comes from `number`, an identity column the database
 * fills. Converting an idea creates a project and links it through project_id. Archived via archived_at;
 * no hard deletes, so the project link restricts deleting a project.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ideas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('number')->generatedAs()->always()->unique();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 16)->default('new')->index();
            $table->foreignUuid('project_id')->nullable()->unique()->constrained('projects')->restrictOnDelete();
            $table->timestampTz('converted_at')->nullable();
            $table->timestampTz('archived_at')->nullable()->index();
            $table->timestampsTz();
        });

        // The enum in app/Domains/Idea is the source; these constraints keep raw SQL honest too.
        DB::statement("ALTER TABLE ideas ADD CONSTRAINT ideas_status_check CHECK (status IN ('new', 'exploring', 'parked', 'converted'))");
        DB::statement('ALTER TABLE ideas ADD CONSTRAINT ideas_description_length_check CHECK (char_length(description) <= 10000)');
        // Converted exactly when linked to a project, with a conversion time: no half-converted rows.
        DB::statement("ALTER TABLE ideas ADD CONSTRAINT ideas_converted_check CHECK ((status = 'converted') = (project_id IS NOT NULL) AND (project_id IS NULL) = (converted_at IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('ideas');
    }
};
