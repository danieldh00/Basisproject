<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Builder tokens and deleting accounts (ADR 0034).
 * - builder_tokens: long-lived bearer tokens for a builder account on /mcp, next to the OAuth connector. Only the
 *   SHA-256 of the token is stored (unique), plus the last four characters as a hint. A token is revoked by setting
 *   revoked_at, never deleted, so the list and the audit log keep their history.
 * - users.deleted_at: the owner deletes an account. The row stays (anonymised e-mail, no secrets), so reports,
 *   comments and the audit log keep showing the name; the account can never sign in again.
 * Expand only: the previous release ignores the new table and column. Rolling back past this release would let a
 * deleted account count as a normal one again: such accounts are also blocked (blocked_at), which that release
 * respects, so a rollback stays safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('builder_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 100);
            $table->char('token_hash', 64)->unique();
            $table->string('hint', 4);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'revoked_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('deleted_at')->nullable();
        });
        // The owner is never deleted (only members and builders): the database refuses it too.
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_owner_not_deleted_check CHECK (role <> 'owner' OR deleted_at IS NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_owner_not_deleted_check');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('deleted_at');
        });
        Schema::dropIfExists('builder_tokens');
    }
};
