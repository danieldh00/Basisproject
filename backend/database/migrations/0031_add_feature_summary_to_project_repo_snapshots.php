<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the project panel and the MCP tools say about a repository snapshot without reading its documents (ADR 0052):
 * how many feature files were stored and why the snapshot is cut off, if it is. Expand only: both columns nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_repo_snapshots', function (Blueprint $table) {
            $table->integer('feature_count')->nullable();
            // tree (GitHub cut the file list off), paths (our 5000 limit), features (too many feature files) or size (their text too large).
            $table->string('truncated_reason', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_repo_snapshots', function (Blueprint $table) {
            $table->dropColumn(['feature_count', 'truncated_reason']);
        });
    }
};
