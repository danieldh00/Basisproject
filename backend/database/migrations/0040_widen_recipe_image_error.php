<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recipe photos (ADR 0061, addendum): `image_error` also carries the message of an unexpected exception, so Claude can
 * see what went wrong through get-recipe. Widened from 40 to 300 characters. Recipes that failed with an unexpected
 * exception (`job:...`) failed on a bug (Guzzle refused the cURL options), not on their link: they get another try, once,
 * by clearing the error so the five-minute sweep (`recipes:fetch-images`) queues them again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->string('image_error', 300)->nullable()->change();
        });
        DB::table('recipes')->where('image_error', 'like', 'job:%')->update(['image_error' => null]);
    }

    public function down(): void
    {
        // Not reversible without losing text: a longer message is cut to the old width.
        DB::table('recipes')->whereRaw('char_length(image_error) > 40')->update(['image_error' => DB::raw('left(image_error, 40)')]);
        Schema::table('recipes', function (Blueprint $table) {
            $table->string('image_error', 40)->nullable()->change();
        });
    }
};
