<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * More than one lifelike room in the 3D house (ADR 0095): which room a file is, and on which level, so the page only
 * fetches what is on the open floor. The file that was already there is the living room on the ground floor.
 * Expand only: the previous release ignores both columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('house_room_files', function (Blueprint $table) {
            $table->string('room', 40)->default('woonkamer');
            $table->unsignedSmallInteger('level')->default(0);
            $table->index('room');
        });
    }

    public function down(): void
    {
        Schema::table('house_room_files', function (Blueprint $table) {
            $table->dropIndex(['room']);
            $table->dropColumn(['room', 'level']);
        });
    }
};
