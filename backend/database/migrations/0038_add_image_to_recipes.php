<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recipe tracker (ADR 0061): a photo of the dish. Claude sends a link (`image_url`); the queue worker, the only part
 * with outgoing network, downloads it, re-encodes it and stores the clean copy in `recipe_images` (base64 text, like the
 * screenshots of reports). `image_error` says why the last download failed. Expand only: new table, nullable columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->string('image_url', 1000)->nullable();
            $table->string('image_error', 40)->nullable();
        });

        Schema::create('recipe_images', function (Blueprint $table) {
            $table->foreignUuid('recipe_id')->primary()->constrained('recipes')->cascadeOnDelete();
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
        Schema::dropIfExists('recipe_images');
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn(['image_url', 'image_error']);
        });
    }
};
