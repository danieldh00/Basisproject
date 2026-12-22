<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Live house page (ADR 0077): the one Home Assistant the dashboard reads, and the last known value of every sensor the
 * page may show. The listener in the scheduler container writes both; the app container only reads the values.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('house_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Origin of Home Assistant: the address that is called and the only one that may embed /huis.
            $table->string('base_url', 200);
            // Long-lived access token, encrypted with APP_KEY; only the listener decrypts it. Never in an API answer.
            $table->text('token');
            $table->string('token_hint', 4);
            // The sensor of the test page; nothing else is ever requested.
            $table->string('entity_id', 255);
            $table->string('error', 32)->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE house_connections ADD CONSTRAINT house_connections_base_url_check CHECK (base_url ~ '^https://[a-z0-9.-]+(:[0-9]{1,5})?$')");
        DB::statement("ALTER TABLE house_connections ADD CONSTRAINT house_connections_entity_id_check CHECK (entity_id ~ '^[a-z0-9_]+[.][a-z0-9_]+$')");
        // At most one connection.
        DB::statement('CREATE UNIQUE INDEX house_connections_single ON house_connections ((true))');

        Schema::create('house_states', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('entity_id', 255)->unique();
            $table->string('name', 120);
            $table->string('state', 255);
            $table->string('unit', 20)->nullable();
            // Home Assistant's own time of the last change, and when the dashboard last read it.
            $table->timestampTz('changed_at');
            $table->timestampTz('seen_at');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('house_states');
        Schema::dropIfExists('house_connections');
    }
};
