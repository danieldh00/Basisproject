<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live house page (ADR 0080): what the listener last read from Home Assistant: its devices, their states, the forecast
 * and history. That says a lot about the people who live there, so the contents are encrypted with APP_KEY.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('house_readings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // What was read: the devices, the states, the forecast, or one period of statistics.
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
    }
};
