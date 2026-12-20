<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recipes and wines belong to one account (ADR 0069). Existing rows go to the owner. Expand, backfill, then NOT NULL in
 * the same migration: the tables are small and the owner row exists before any recipe or wine does.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['recipes', 'wines'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->uuid('user_id')->nullable();
            });
        }

        $owner = DB::table('users')->where('role', 'owner')->orderBy('created_at')->value('id');
        if ($owner !== null) {
            foreach (['recipes', 'wines'] as $name) {
                DB::table($name)->whereNull('user_id')->update(['user_id' => $owner]);
            }
        }

        foreach (['recipes', 'wines'] as $name) {
            // Without an owner there cannot be rows (fresh database); with one every row is filled above.
            if (DB::table($name)->whereNull('user_id')->doesntExist()) {
                DB::statement("ALTER TABLE {$name} ALTER COLUMN user_id SET NOT NULL");
            }
            Schema::table($name, function (Blueprint $table) {
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['recipes', 'wines'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->dropIndex(['user_id']);
                $table->dropColumn('user_id');
            });
        }
    }
};
