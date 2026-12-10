<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Microsoft 365 koppeling (ADR 0045). microsoft_connections holds the one Entra app the dashboard created for itself
 * and the shared mailbox it works in; the client secret is encrypted (APP_KEY). inbound_mails remembers which mails
 * were handled (by Message-ID, never the content), so a mail is never turned into a reaction twice. A reaction that
 * came in by mail gets `via = 'mail'` on the conversation line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsoft_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Exactly one connection: the unique, always-true column makes a second row impossible.
            $table->boolean('singleton')->default(true)->unique();
            $table->string('tenant_id', 40);
            $table->string('client_id', 40);
            $table->string('app_object_id', 40);
            $table->string('service_principal_id', 40);
            $table->text('client_secret');
            $table->timestampTz('secret_expires_at')->nullable();
            $table->string('mailbox', 254);
            // The admin who connected: only used as the mailbox the app must NOT reach when the scope is verified.
            $table->string('admin_address', 254);
            // graph = app and secret made; mailbox = shared mailbox and scope made, not verified yet; verified = scope proven.
            $table->string('stage', 10)->default('graph');
            $table->string('error', 40)->nullable();
            $table->string('error_detail', 300)->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('last_polled_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE microsoft_connections ADD CONSTRAINT microsoft_connections_singleton_check CHECK (singleton)');
        DB::statement("ALTER TABLE microsoft_connections ADD CONSTRAINT microsoft_connections_stage_check CHECK (stage IN ('graph', 'mailbox', 'verified'))");

        Schema::create('inbound_mails', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('message_id', 300)->unique();
            // accepted | auto_reply | auth_failed | unknown_sender | no_report | ambiguous | no_access | empty | report_full
            $table->string('result', 20);
            $table->foreignUuid('report_id')->nullable()->constrained('reports')->nullOnDelete();
            $table->timestampTz('received_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->index('created_at');
        });

        DB::statement('ALTER TABLE report_comments DROP CONSTRAINT report_comments_via_check');
        DB::statement("ALTER TABLE report_comments ADD CONSTRAINT report_comments_via_check CHECK (via IN ('dashboard', 'mcp', 'mail'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE report_comments SET via = 'dashboard' WHERE via = 'mail'");
        DB::statement('ALTER TABLE report_comments DROP CONSTRAINT report_comments_via_check');
        DB::statement("ALTER TABLE report_comments ADD CONSTRAINT report_comments_via_check CHECK (via IN ('dashboard', 'mcp'))");
        Schema::dropIfExists('inbound_mails');
        Schema::dropIfExists('microsoft_connections');
    }
};
