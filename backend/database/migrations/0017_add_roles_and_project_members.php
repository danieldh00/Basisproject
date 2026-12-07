<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * More than one user (ADR 0026). Every existing account becomes the owner; new accounts are members who only see the
 * projects in project_members. blocked_at locks an
 * account without deleting it, so the audit log keeps pointing at it. Expand only: the previous release ignores the new
 * columns and table. Security: that previous release has no RestrictMembers and no blocked check, so it would treat every
 * member and builder as the owner. Never roll the code back past this release while such accounts exist (ADR 0026).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 8)->default('member');
            $table->timestampTz('blocked_at')->nullable();
        });
        // The accounts that exist today are the owner (there was exactly one).
        DB::table('users')->update(['role' => 'owner']);
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('owner', 'member', 'builder'))");

        Schema::create('project_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['user_id', 'project_id']);
            $table->index('project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_members');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'blocked_at']);
        });
    }
};
