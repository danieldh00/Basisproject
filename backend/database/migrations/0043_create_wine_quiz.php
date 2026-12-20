<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wine cellar (ADR 0068): the answers of the taste quiz, one row per user. The quiz gives a starting taste profile before
 * there are enough rated wines. Expand only: new table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wine_quiz', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->jsonb('answers');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wine_quiz');
    }
};
