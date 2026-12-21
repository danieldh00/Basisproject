<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lists (Lijstjes, ADR 0073): shopping lists and other to-do lists that live in the dashboard instead of in Home
 * Assistant. A list belongs to one account and is shared per list (`list_members`). Items get their id from the phone
 * (uuid), so an offline write queue can send them later without id mapping; `list_mutations` makes every queued
 * mutation idempotent. Shop names are plain text on items and products: an item keeps its label when the shop is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 80);
            $table->integer('position')->default(0);
            $table->boolean('templates_enabled')->default(false);
            $table->boolean('stores_enabled')->default(false);
            // Only for the one-off import from the Home Assistant add-on: makes the import repeatable.
            $table->string('ha_entity_id', 100)->nullable()->unique();
            $table->timestampsTz();
            $table->index('owner_id');
        });

        Schema::create('list_members', function (Blueprint $table) {
            $table->foreignUuid('list_id')->constrained('lists')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->primary(['list_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('list_stores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('list_id')->constrained('lists')->cascadeOnDelete();
            $table->string('name', 60);
            $table->integer('position')->default(0);
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement('CREATE UNIQUE INDEX list_stores_list_name_unique ON list_stores (list_id, lower(name))');

        Schema::create('list_products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('list_id')->constrained('lists')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('name_key', 120);
            $table->string('store_name', 60)->nullable();
            // Pack size ({quantity, unit}) as the shop sells it, or null.
            $table->jsonb('pack')->nullable();
            $table->timestampsTz();
            $table->unique(['list_id', 'name_key']);
        });

        Schema::create('list_product_aliases', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('product_id')->constrained('list_products')->cascadeOnDelete();
            $table->string('alias', 100);
            $table->string('alias_key', 120);
            $table->unique(['product_id', 'alias_key']);
        });

        Schema::create('list_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('list_id')->constrained('lists')->cascadeOnDelete();
            $table->string('name', 200);
            $table->text('note')->default('');
            $table->string('store_name', 60)->nullable();
            $table->foreignUuid('product_id')->nullable()->constrained('list_products')->nullOnDelete();
            $table->string('status', 8)->default('open');
            $table->double('position');
            $table->date('due_date')->nullable();
            $table->timestampTz('completed_at')->nullable();
            // Where the item came from: null (typed in the app) or `recipe:<title>`.
            $table->string('source', 100)->nullable();
            $table->integer('version')->default(1);
            $table->timestampsTz();
            $table->index(['list_id', 'status', 'position']);
        });

        Schema::create('list_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('list_id')->constrained('lists')->cascadeOnDelete();
            $table->string('name', 60);
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('list_template_items', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('template_id')->constrained('list_templates')->cascadeOnDelete();
            $table->integer('position');
            $table->string('name', 200);
            $table->unique(['template_id', 'position']);
        });

        // Suggestions while typing: what was added before on this list, and how often.
        Schema::create('list_item_history', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('list_id')->constrained('lists')->cascadeOnDelete();
            $table->string('item_key', 200);
            $table->string('summary', 200);
            $table->integer('use_count')->default(1);
            $table->timestampTz('last_used_at');
            $table->unique(['list_id', 'item_key']);
        });

        // Idempotency of the offline write queue: a mutation id that was seen returns its stored result.
        Schema::create('list_mutations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->jsonb('result');
            $table->timestampTz('created_at')->useCurrent();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        foreach (['list_mutations', 'list_item_history', 'list_template_items', 'list_templates', 'list_items', 'list_product_aliases', 'list_products', 'list_stores', 'list_members', 'lists'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
