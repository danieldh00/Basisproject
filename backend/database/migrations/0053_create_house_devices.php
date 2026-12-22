<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Live house page (ADR 0079): the device file (what stands where and which entities belong to it) and what the listener
 * last read for it. Both say a lot about the people who live there, so the contents are encrypted with APP_KEY.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('house_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('content');
            $table->timestampsTz();
        });
        // At most one device file.
        DB::statement('CREATE UNIQUE INDEX house_devices_single ON house_devices ((true))');

        Schema::create('house_readings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // What was read: the states, the forecast, or one period of statistics.
            $table->string('key', 80)->unique();
            $table->text('content')->nullable();
            $table->string('error', 32)->nullable();
            // Set by the page when it needs this reading, cleared by the listener when it has tried.
            $table->timestampTz('wanted_at')->nullable();
            $table->timestampTz('tried_at')->nullable();
            $table->timestampTz('fetched_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('house_readings');
        Schema::dropIfExists('house_devices');
    }
};
