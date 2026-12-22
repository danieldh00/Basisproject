<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Live house page (ADR 0078): the house file, i.e. the measurements the 3D house is built from. Private data, so it is
 * encrypted with APP_KEY and only served to the signed-in owner; never in the repository or in the web files.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('house_models', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('content');
            $table->timestampsTz();
        });
        // At most one house.
        DB::statement('CREATE UNIQUE INDEX house_models_single ON house_models ((true))');
    }

    public function down(): void
    {
        Schema::dropIfExists('house_models');
    }
};
