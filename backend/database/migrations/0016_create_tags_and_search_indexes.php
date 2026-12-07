<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tags on projects and ideas, and trigram indexes for the global search (ADR 0024).
 * A tag is a lower-case name (lower-cased by the app; no lower() check here, since its Unicode rules can
 * differ from PHP's) with a colour from a fixed set; the link tables cascade when a tag goes, so
 * deleting a tag never touches a project or idea. pg_trgm is a trusted extension (PostgreSQL 13+), so the
 * migration role, which owns the database, may create it without superuser rights.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('tags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 30)->unique();
            $table->string('color', 10)->default('gray');
            $table->timestampsTz();
        });
        // The TagName and TagColor classes in app/Domains/Tag are the source; these keep raw SQL honest too.
        DB::statement("ALTER TABLE tags ADD CONSTRAINT tags_name_check CHECK (char_length(name) BETWEEN 1 AND 30 AND name !~ '[[:space:],#]')");
        DB::statement("ALTER TABLE tags ADD CONSTRAINT tags_color_check CHECK (color IN ('gray', 'orange', 'blue', 'green', 'purple', 'red'))");

        Schema::create('project_tag', function (Blueprint $table) {
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUuid('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->primary(['project_id', 'tag_id']);
            $table->index('tag_id');
        });

        Schema::create('idea_tag', function (Blueprint $table) {
            $table->foreignUuid('idea_id')->constrained('ideas')->cascadeOnDelete();
            $table->foreignUuid('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->primary(['idea_id', 'tag_id']);
            $table->index('tag_id');
        });

        // ILIKE '%term%' and word similarity (<%) both use these GIN trigram indexes.
        DB::statement('CREATE INDEX projects_name_trgm ON projects USING gin (name gin_trgm_ops)');
        DB::statement('CREATE INDEX projects_description_trgm ON projects USING gin (description gin_trgm_ops)');
        DB::statement('CREATE INDEX ideas_title_trgm ON ideas USING gin (title gin_trgm_ops)');
        DB::statement('CREATE INDEX ideas_description_trgm ON ideas USING gin (description gin_trgm_ops)');
        DB::statement('CREATE INDEX project_tasks_title_trgm ON project_tasks USING gin (title gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS project_tasks_title_trgm');
        DB::statement('DROP INDEX IF EXISTS ideas_description_trgm');
        DB::statement('DROP INDEX IF EXISTS ideas_title_trgm');
        DB::statement('DROP INDEX IF EXISTS projects_description_trgm');
        DB::statement('DROP INDEX IF EXISTS projects_name_trgm');
        Schema::dropIfExists('idea_tag');
        Schema::dropIfExists('project_tag');
        Schema::dropIfExists('tags');
        // The extension stays: dropping it needs the owner and other objects may use it.
    }
};
