<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Status monitor, follow-up (ADR 0072): a monitor can be muted for a while (maintenance: still checked, no tickets and
 * no alerts) and https monitors remember when their certificate expires; an expiring certificate is an incident of
 * kind `ssl`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->timestampTz('muted_until')->nullable();
            $table->timestampTz('ssl_expires_at')->nullable();
            $table->timestampTz('ssl_checked_at')->nullable();
        });
        DB::statement('ALTER TABLE monitor_incidents DROP CONSTRAINT monitor_incidents_kind_check');
        DB::statement("ALTER TABLE monitor_incidents ADD CONSTRAINT monitor_incidents_kind_check CHECK (kind IN ('down', 'log', 'ssl'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM monitor_incidents WHERE kind = 'ssl'");
        DB::statement('ALTER TABLE monitor_incidents DROP CONSTRAINT monitor_incidents_kind_check');
        DB::statement("ALTER TABLE monitor_incidents ADD CONSTRAINT monitor_incidents_kind_check CHECK (kind IN ('down', 'log'))");
        Schema::table('monitors', function (Blueprint $table) {
            $table->dropColumn(['muted_until', 'ssl_expires_at', 'ssl_checked_at']);
        });
    }
};
