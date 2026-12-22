<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per user which kinds of push notification they want (ADR 0079). Only choices the user made; a missing row follows the
 * default in PushTopic. Expand only: the previous release does not read this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('topic', 40);
            $table->boolean('enabled');
            $table->timestampsTz();
            $table->unique(['user_id', 'topic']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_preferences');
    }
};
