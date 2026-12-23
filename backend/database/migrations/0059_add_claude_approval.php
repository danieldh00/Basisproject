<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Claude may approve a request it tested itself, per project (ADR 0094).
 * - projects.claude_may_approve: off by default. The owner asked for it to be on from the start for PRJ-0002.
 * - approved_via tells how the approval was given (dashboard or mcp; null = dashboard, from before this column) and
 *   approval_comment_id points to the comment with the test report. Both only mean something while approved_at is set.
 * - refused_round is the last test round a person refused or withdrew the approval of; Claude cannot approve that round.
 * Expand only: the previous release ignores all of these columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('claude_may_approve')->default(false);
        });
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->string('approved_via', 20)->nullable();
            $table->foreignUuid('approval_comment_id')->nullable()->constrained('report_comments')->nullOnDelete();
            $table->integer('refused_round')->nullable();
            $table->index('approval_comment_id');
        });
        DB::table('projects')->where('number', 2)->update(['claude_may_approve' => true]);
    }

    public function down(): void
    {
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approval_comment_id');
            $table->dropColumn(['approved_via', 'refused_round']);
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('claude_may_approve');
        });
    }
};
