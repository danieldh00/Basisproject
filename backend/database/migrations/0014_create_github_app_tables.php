<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GitHub koppeling as a GitHub App (ADR 0021). github_apps holds the one app the dashboard created through the
 * manifest flow, with its secrets encrypted (APP_KEY), and the installation that picks the repositories.
 * github_repo_imports remembers which repository already got a project, so a deleted project is not recreated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('github_apps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Exactly one app: the unique, always-true column makes a second row impossible.
            $table->boolean('singleton')->default(true)->unique();
            $table->bigInteger('app_id');
            $table->string('slug', 100);
            $table->string('name', 100);
            $table->string('owner_login', 100);
            $table->string('html_url', 300);
            $table->string('client_id', 80);
            $table->text('client_secret');
            $table->text('private_key');
            $table->text('webhook_secret')->nullable();
            $table->bigInteger('installation_id')->nullable();
            $table->string('installation_account', 100)->nullable();
            $table->string('installation_url', 300)->nullable();
            $table->timestampTz('installed_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE github_apps ADD CONSTRAINT github_apps_singleton_check CHECK (singleton)');

        Schema::create('github_repo_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('repo_id')->unique();
            $table->string('full_name', 140);
            $table->foreignUuid('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('github_repo_imports');
        Schema::dropIfExists('github_apps');
    }
};
