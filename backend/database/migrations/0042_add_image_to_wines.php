<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wine cellar (ADR 0067): a photo of the bottle, so the owner recognises a wine by sight. Same mechanism as the recipe
 * photo (ADR 0061): Claude sends a link (`image_url`), the queue worker downloads it and stores a clean copy in
 * `wine_images`; `image_error` says why the last download failed. Expand only: new table, nullable columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wines', function (Blueprint $table) {
            $table->string('image_url', 1000)->nullable();
            $table->string('image_error', 300)->nullable();
        });

        Schema::create('wine_images', function (Blueprint $table) {
            $table->foreignUuid('wine_id')->primary()->constrained('wines')->cascadeOnDelete();
            $table->string('mime', 20);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('size');
            $table->text('content');
            $table->string('source_url', 1000);
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wine_images');
        Schema::table('wines', function (Blueprint $table) {
            $table->dropColumn(['image_url', 'image_error']);
        });
    }
};
