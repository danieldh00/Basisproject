<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GitHub activity per project (ADR 0022): CI state on the default branch, open pull requests, latest commits and the
 * live version (latest release plus the commits after it). One row per project, overwritten by the queue every
 * ten minutes; the lists are small JSON arrays (at most five items), validated before they are stored.
 * github_apps.permissions remembers which read permissions the installation granted, so the app can show the
 * owner which ones still need accepting on GitHub.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_github_activity', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->unique()->constrained('projects')->cascadeOnDelete();
            // The repository this data belongs to; a changed link on the project makes the row stale, not wrong.
            $table->string('github_repo', 140);
            $table->string('default_branch', 255)->nullable();
            $table->string('ci_state', 16)->nullable();
            $table->string('ci_url', 500)->nullable();
            $table->timestampTz('ci_at')->nullable();
            $table->integer('open_pulls')->nullable();
            $table->jsonb('pulls')->nullable();
            $table->jsonb('commits')->nullable();
            $table->string('release_tag', 255)->nullable();
            $table->string('release_url', 500)->nullable();
            $table->timestampTz('release_at')->nullable();
            $table->integer('commits_since_release')->nullable();
            // Parts GitHub refused for lack of a permission (e.g. ["ci"]); shown as "geen toegang", not as an error.
            $table->jsonb('unavailable')->default('[]');
            $table->string('error', 32)->nullable();
            $table->timestampTz('fetched_at')->nullable();
            $table->timestampTz('attempted_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE project_github_activity ADD CONSTRAINT project_github_activity_ci_state_check CHECK (ci_state IN ('success', 'failure', 'pending', 'none'))");
        DB::statement('ALTER TABLE project_github_activity ADD CONSTRAINT project_github_activity_counts_check CHECK (open_pulls >= 0 AND commits_since_release >= 0)');

        Schema::table('github_apps', function (Blueprint $table) {
            $table->jsonb('permissions')->nullable();
            $table->timestampTz('permissions_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('github_apps', function (Blueprint $table) {
            $table->dropColumn(['permissions', 'permissions_checked_at']);
        });
        Schema::dropIfExists('project_github_activity');
    }
};
