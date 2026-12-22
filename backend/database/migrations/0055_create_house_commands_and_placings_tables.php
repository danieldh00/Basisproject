<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live house page (ADR 0081): commands for Home Assistant on their way through the listener, and where the owner put the
 * devices and power streams in the house. Both say something about the home, so the contents are encrypted with APP_KEY.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('house_commands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('device', 40);
            $table->string('action', 20);
            // The call to Home Assistant and the state that proves it worked.
            $table->text('content');
            $table->string('status', 12)->default('waiting');
            $table->string('error', 32)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
        });

        Schema::create('house_placings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // A device, or one of the streams grid, solar and unmeasured.
            $table->string('item', 40)->unique();
            $table->text('content');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('house_placings');
        Schema::dropIfExists('house_commands');
    }
};
