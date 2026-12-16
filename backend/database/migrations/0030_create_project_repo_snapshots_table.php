<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Repository snapshot per project (ADR 0052): the file tree, a few documentation files and the ADR titles of the
 * linked GitHub repository, read by the queue when the tree changes and served to Claude over MCP. One row per
 * project, overwritten. No code bodies are stored: only paths and an allowlist of documentation files.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_repo_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->unique()->constrained('projects')->cascadeOnDelete();
            // The repository this data belongs to; a changed link on the project makes the row stale, not wrong.
            $table->string('github_repo', 140);
            $table->string('default_branch', 255)->nullable();
            $table->string('tree_sha', 40)->nullable();
            $table->string('commit_sha', 40)->nullable();
            // Whether GitHub cut the tree off or we hit our own limit.
            $table->boolean('truncated')->default(false);
            // Newline-separated file paths (searchable), at most 5000.
            $table->text('paths')->nullable();
            // [{path, files}]: folders up to three levels deep with their file count.
            $table->jsonb('modules')->nullable();
            // [{path, text}]: allowlisted documentation files, capped in size.
            $table->jsonb('docs')->nullable();
            // [{path, number, title}]: from the file names under docs/adr.
            $table->jsonb('adrs')->nullable();
            $table->string('error', 32)->nullable();
            $table->timestampTz('fetched_at')->nullable();
            $table->timestampTz('attempted_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_repo_snapshots');
    }
};
