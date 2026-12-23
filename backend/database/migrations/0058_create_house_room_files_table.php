<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lifelike room of the 3D house (ADR 0092): shapes, materials and light that were worked out beforehand, in three parts.
 * Private like the house file, so encrypted with APP_KEY and only served to the signed-in owner.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('house_room_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // SHA-256 of the whole file: the parts of one file belong together.
            $table->string('revision', 64);
            $table->string('part', 16);
            $table->unsignedInteger('bytes');
            $table->text('content');
            $table->timestampsTz();
            $table->unique(['revision', 'part']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('house_room_files');
    }
};
