<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Objects inside json fields of external sources were mirrored as lists. Without a cursor the next sync pulls every
 * collection once more and stores them as the source has them (FieldValues). No schema change.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('external_collections')->update(['cursor_since' => null]);
    }

    public function down(): void
    {
        // Nothing to undo: the sync sets the cursor again.
    }
};
