<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GitHub repository per project, whose issues become tasks (P1d, ADR 0017). All columns nullable (expand only).
 * github_sync_error holds a short code (GithubSyncError), not a message: the SPA shows the Dutch text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('github_repo', 140)->nullable();
            $table->timestampTz('github_synced_at')->nullable();
            $table->timestampTz('github_sync_attempted_at')->nullable();
            $table->string('github_sync_error', 32)->nullable();
        });

        // owner/name as GitHub allows it; the FormRequest checks the same, this keeps raw SQL honest too.
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_github_repo_check CHECK (github_repo ~ '^[A-Za-z0-9][A-Za-z0-9-]{0,38}/[A-Za-z0-9._-]{1,100}$' AND github_repo !~ '/\\.\\.?$')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE projects DROP CONSTRAINT IF EXISTS projects_github_repo_check');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['github_repo', 'github_synced_at', 'github_sync_attempted_at', 'github_sync_error']);
        });
    }
};
