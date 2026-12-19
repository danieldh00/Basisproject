<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recipe tracker (ADR 0059): an ingredient line can name the step it is used in, so the cook view shows it with that
 * step. Nullable (a line for no particular step stays in the overview only). Expand only: the previous release does
 * not read the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipe_ingredients', function (Blueprint $table) {
            $table->unsignedSmallInteger('step_position')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recipe_ingredients', function (Blueprint $table) {
            $table->dropColumn('step_position');
        });
    }
};
