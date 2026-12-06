<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * External sources (ADR 0018): other apps that describe their own data through an admin API (/meta). The dashboard
 * keeps a read mirror per source (collections + records) and queues changes it sends back (external_changes).
 * Everything hangs off one source row and cascades with it, so sources never share state.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_sources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80)->unique();
            $table->string('base_url', 300);
            // Folder name under the secrets directory of the queue container; never the secret itself.
            $table->string('secret_ref', 40)->unique();
            $table->boolean('enabled')->default(true);
            $table->string('contract_version', 20)->nullable();
            $table->string('app_name', 80)->nullable();
            $table->string('app_version', 40)->nullable();
            $table->timestampTz('last_sync_at')->nullable();
            $table->timestampTz('sync_attempted_at')->nullable();
            $table->string('sync_error', 32)->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE external_sources ADD CONSTRAINT external_sources_secret_ref_check CHECK (secret_ref ~ '^[a-z0-9][a-z0-9-]{0,39}$')");
        DB::statement("ALTER TABLE external_sources ADD CONSTRAINT external_sources_base_url_check CHECK (base_url ~ '^https?://')");

        Schema::create('external_collections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('external_sources')->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('label', 120);
            // The collection as the source describes it (fields, flags), already validated.
            $table->jsonb('meta');
            $table->string('contract_version', 20);
            // Highest updatedAt seen (epoch ms): the next sync asks for changes since then.
            $table->bigInteger('cursor_since')->nullable();
            $table->timestampTz('synced_at')->nullable();
            // Gone from /meta: hidden, records kept until it returns or the source is removed.
            $table->timestampTz('removed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['source_id', 'name']);
            // Target of the composite foreign keys below: a record or change always belongs to its collection's source.
            $table->unique(['id', 'source_id']);
        });
        DB::statement("ALTER TABLE external_collections ADD CONSTRAINT external_collections_name_check CHECK (name ~ '^[A-Za-z][A-Za-z0-9_-]{0,63}$')");

        Schema::create('external_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('external_sources')->cascadeOnDelete();
            $table->uuid('collection_id');
            $table->foreign(['collection_id', 'source_id'])->references(['id', 'source_id'])->on('external_collections')->cascadeOnDelete();
            $table->string('remote_id', 200);
            $table->bigInteger('remote_version');
            // The source's own order (changedAt, else the version): decides which of two versions is newer.
            $table->bigInteger('remote_order');
            $table->boolean('deleted')->default(false);
            $table->jsonb('data');
            $table->timestampTz('synced_at');
            $table->timestampsTz();
            $table->unique(['source_id', 'collection_id', 'remote_id']);
            $table->index(['collection_id', 'deleted', 'remote_version']);
        });

        Schema::create('external_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('external_sources')->cascadeOnDelete();
            $table->uuid('collection_id');
            $table->foreign(['collection_id', 'source_id'])->references(['id', 'source_id'])->on('external_collections')->cascadeOnDelete();
            $table->string('remote_id', 200)->nullable();
            $table->string('action', 8);
            $table->jsonb('payload')->nullable();
            $table->bigInteger('base_version')->nullable();
            $table->string('status', 12)->default('pending');
            $table->string('error', 32)->nullable();
            $table->string('message', 500)->nullable();
            // Sent as X-Request-Id, so both audit logs can be matched.
            $table->uuid('request_id')->unique();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();
            $table->index(['source_id', 'status']);
            $table->index(['collection_id', 'remote_id', 'status']);
        });
        DB::statement("ALTER TABLE external_changes ADD CONSTRAINT external_changes_action_check CHECK (action IN ('create', 'update', 'delete'))");
        DB::statement("ALTER TABLE external_changes ADD CONSTRAINT external_changes_status_check CHECK (status IN ('pending', 'done', 'conflict', 'failed'))");
        DB::statement("ALTER TABLE external_changes ADD CONSTRAINT external_changes_target_check CHECK (action = 'create' OR remote_id IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('external_changes');
        Schema::dropIfExists('external_records');
        Schema::dropIfExists('external_collections');
        Schema::dropIfExists('external_sources');
    }
};
