<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The link with the old list app is gone (ADR 0073), so its address and encrypted token must not stay behind.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('app_settings')->where('key', 'shopping_list')->delete();
    }

    public function down(): void
    {
        // The token cannot be restored; link again after a rollback.
    }
};
