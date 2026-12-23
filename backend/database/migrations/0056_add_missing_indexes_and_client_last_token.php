<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes on references that grow: PostgreSQL does not make them itself, and deleting a task, product or report looks
 * them up. And when an OAuth client last got a token, so the daily clean-up can keep clients that were connected once
 * (ADR 0090).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_log', fn (Blueprint $table) => $table->index('report_id'));
        Schema::table('inbound_mails', fn (Blueprint $table) => $table->index('report_id'));
        Schema::table('monitor_incidents', fn (Blueprint $table) => $table->index('task_id'));
        Schema::table('list_items', fn (Blueprint $table) => $table->index('product_id'));

        Schema::table('oauth_clients', fn (Blueprint $table) => $table->timestampTz('last_token_at')->nullable());
        DB::statement('UPDATE oauth_clients SET last_token_at = (SELECT max(t.created_at) FROM oauth_access_tokens t WHERE t.client_id = oauth_clients.id)');
    }

    public function down(): void
    {
        Schema::table('oauth_clients', fn (Blueprint $table) => $table->dropColumn('last_token_at'));

        Schema::table('list_items', fn (Blueprint $table) => $table->dropIndex(['product_id']));
        Schema::table('monitor_incidents', fn (Blueprint $table) => $table->dropIndex(['task_id']));
        Schema::table('inbound_mails', fn (Blueprint $table) => $table->dropIndex(['report_id']));
        Schema::table('mail_log', fn (Blueprint $table) => $table->dropIndex(['report_id']));
    }
};
