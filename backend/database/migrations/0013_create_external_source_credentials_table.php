<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tokens of external sources set in the app (ADR 0020) instead of a file on the server. One row per source,
 * removed with it. The secret columns hold Laravel-encrypted values (APP_KEY), never plain text; token_hint keeps
 * only the last four characters so the screen can show which token is set. secret_ref becomes optional: the file
 * stays as a fallback for sources that still use it (expand only, the previous release keeps working).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_source_credentials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->unique()->constrained('external_sources')->cascadeOnDelete();
            $table->text('token');
            $table->text('access_client_id')->nullable();
            $table->text('access_client_secret')->nullable();
            $table->string('token_hint', 4);
            $table->timestampsTz();
        });
        // Both halves of the Cloudflare Access service token, or neither.
        DB::statement('ALTER TABLE external_source_credentials ADD CONSTRAINT external_source_credentials_access_check CHECK ((access_client_id IS NULL) = (access_client_secret IS NULL))');

        Schema::table('external_sources', function (Blueprint $table) {
            $table->string('secret_ref', 40)->nullable()->change();
        });
    }

    /**
     * Deliberately leaves secret_ref nullable: sources created without one would block NOT NULL. Expand-only
     * (ADR 0005); rolling back means the previous image, which reads the nullable column fine.
     */
    public function down(): void
    {
        Schema::dropIfExists('external_source_credentials');
    }
};
