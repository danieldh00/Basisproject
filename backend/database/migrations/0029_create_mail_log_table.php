<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Maillog (ADR 0049): one row per send attempt of an outgoing mail, so the owner sees in Instellingen whether a mail
 * went out. Holds the recipients and subject, never the body. A failed attempt carries a short error; the queue may
 * retry, so one mail can show several failed rows and then a sent one. Pruned after 90 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('status', 10);
            $table->string('recipients', 500);
            $table->string('subject', 300);
            $table->foreignUuid('report_id')->nullable()->constrained('reports')->nullOnDelete();
            $table->string('error', 300)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index('created_at');
        });
        DB::statement("ALTER TABLE mail_log ADD CONSTRAINT mail_log_status_check CHECK (status IN ('sent', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_log');
    }
};
