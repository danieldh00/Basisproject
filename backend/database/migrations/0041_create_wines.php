<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Wine cellar (ADR 0066): wines with a taste profile that Claude fills in over MCP, the owner's own verdict per wine
 * (the base of the taste profile), and a pairing profile on recipes for the wine-with-meal match. Expand only: a new
 * table and one nullable column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 200);
            $table->string('producer', 200)->nullable();
            $table->smallInteger('vintage')->nullable();
            $table->string('kind', 20);
            $table->jsonb('grapes')->default('[]');
            $table->string('region', 120)->nullable();
            $table->string('country', 80)->nullable();
            $table->smallInteger('alcohol_tenths')->nullable();
            $table->smallInteger('bottles')->default(0);
            $table->string('location', 100)->nullable();
            $table->smallInteger('drink_from')->nullable();
            $table->smallInteger('drink_until')->nullable();
            $table->smallInteger('serving_temp_c')->nullable();
            $table->integer('price_cents')->nullable();
            // Taste profile, 1 (low) to 5 (high), filled by Claude from sources on the internet.
            $table->smallInteger('body')->nullable();
            $table->smallInteger('acidity')->nullable();
            $table->smallInteger('tannin')->nullable();
            $table->smallInteger('sweetness')->nullable();
            $table->smallInteger('oak')->nullable();
            $table->smallInteger('fruit')->nullable();
            $table->jsonb('aromas')->default('[]');
            $table->text('pairs_with')->nullable();
            $table->text('tasting_notes')->nullable();
            $table->text('notes')->nullable();
            $table->jsonb('sources')->default('[]');
            $table->jsonb('estimated')->default('[]');
            // The owner's own verdict: liked, ok or disliked, with plain words for what stood out.
            $table->string('verdict', 10)->nullable();
            $table->boolean('would_rebuy')->nullable();
            $table->jsonb('impressions')->default('[]');
            $table->timestampTz('rated_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->index(['archived_at', 'name']);
        });

        foreach (['body', 'acidity', 'tannin', 'sweetness', 'oak', 'fruit'] as $column) {
            DB::statement("alter table wines add constraint wines_{$column}_range check ({$column} is null or {$column} between 1 and 5)");
        }
        DB::statement("alter table wines add constraint wines_bottles_range check (bottles >= 0)");

        Schema::table('recipes', function (Blueprint $table) {
            $table->jsonb('pairing')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn('pairing');
        });
        Schema::dropIfExists('wines');
    }
};
