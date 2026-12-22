<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tester per project (ADR 0076): a member with is_tester may approve or refuse every "te testen" task of that project.
 * The mark lives on the membership, so taking the project away takes the mark along. Expand only: the previous release
 * ignores the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_members', function (Blueprint $table) {
            $table->boolean('is_tester')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('project_members', function (Blueprint $table) {
            $table->dropColumn('is_tester');
        });
    }
};
