<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recipe tracker (ADR 0054): recipes per cooking device with ingredient lines and steps. Quantities are decimals (they
 * are not money), scaling is done by the app from `scale_by` and `scale_amount`. Expand only: new tables, the
 * previous release does not read them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('appliance', 20);
            $table->string('title', 200);
            $table->text('summary')->nullable();
            $table->string('heat_source', 20)->nullable();
            $table->string('scale_by', 10)->default('servings');
            $table->unsignedInteger('scale_amount')->default(4);
            $table->string('scale_label', 100)->nullable();
            $table->unsignedInteger('total_minutes')->nullable();
            $table->unsignedSmallInteger('temperature_c')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->index(['appliance', 'archived_at']);
        });

        Schema::create('recipe_ingredients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('recipe_id')->constrained('recipes')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 200);
            $table->decimal('quantity', 10, 3)->nullable();
            $table->string('unit', 20)->nullable();
            $table->boolean('scales')->default(true);
            $table->string('note', 200)->nullable();
            $table->unique(['recipe_id', 'position']);
        });

        Schema::create('recipe_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('recipe_id')->constrained('recipes')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('body');
            $table->unsignedInteger('timer_seconds')->nullable();
            $table->boolean('timer_scales')->default(false);
            $table->unsignedSmallInteger('heat_level')->nullable();
            $table->unsignedSmallInteger('temperature_c')->nullable();
            $table->string('done_when', 300)->nullable();
            $table->text('illustration_svg')->nullable();
            $table->unique(['recipe_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_steps');
        Schema::dropIfExists('recipe_ingredients');
        Schema::dropIfExists('recipes');
    }
};
