<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Questions and tests that wait for the next bundled notice of a user, and when that user last got one (ADR 0091).
 * Expand only: the previous release does not read either and keeps sending one notice per task.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_notices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('report_id')->constrained('project_tasks')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->timestampTz('created_at');
            $table->unique(['user_id', 'report_id', 'kind']);
            $table->index('report_id');
        });
        Schema::table('users', fn (Blueprint $table) => $table->timestampTz('report_notice_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('report_notice_at'));
        Schema::dropIfExists('report_notices');
    }
};
