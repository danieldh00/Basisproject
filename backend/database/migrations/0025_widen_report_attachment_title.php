<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Screenshots of a report get a short description (ADR 0040), stored in report_attachments.title like the title of a
 * mockup option. 80 characters was enough for an option title, not for "what is on this image": widen to 200.
 * Expand only: widening a varchar keeps every row and the previous release reads it the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE report_attachments ALTER COLUMN title TYPE varchar(200)');
    }

    public function down(): void
    {
        DB::statement('UPDATE report_attachments SET title = left(title, 80) WHERE length(title) > 80');
        DB::statement('ALTER TABLE report_attachments ALTER COLUMN title TYPE varchar(80)');
    }
};
