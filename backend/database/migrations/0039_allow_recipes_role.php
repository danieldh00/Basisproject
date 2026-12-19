<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// A recipes account (ADR 0062): a person who only reads recipes in the mobile app.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('owner', 'member', 'builder', 'recipes'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM users WHERE role = 'recipes'");
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('owner', 'member', 'builder'))");
    }
};
