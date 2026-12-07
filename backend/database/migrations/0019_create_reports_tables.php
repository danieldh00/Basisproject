<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reports (meldingen, ADR 0028): bugs and wishes a member files for a project, and an AI builder picks up through MCP.
 * The readable code TAK-0001 comes from `number`, an identity column. Comments are the conversation, also every status
 * change. Attachments are screenshots of the reporter and mockup options (A, B, C) of the builder; the image itself is
 * stored re-encoded in the database (as base64 text), so it goes along in every backup and needs no volume.
 * Expand only: the previous release does not know these tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('number')->generatedAs()->always()->unique();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUuid('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 8);
            $table->string('priority', 8)->default('normal');
            $table->string('title', 200);
            $table->text('body');
            $table->string('page', 200)->nullable();
            $table->string('device', 8)->nullable();
            $table->string('status', 10)->default('accepted');
            $table->integer('pr_number')->nullable();
            $table->string('pr_url', 300)->nullable();
            $table->string('version', 40)->nullable();
            $table->string('rejection_reason', 1000)->nullable();
            $table->timestampsTz();

            $table->index(['project_id', 'status', 'updated_at']);
        });
        DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_type_check CHECK (type IN ('bug', 'wish'))");
        DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_priority_check CHECK (priority IN ('low', 'normal', 'high'))");
        DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_device_check CHECK (device IN ('phone', 'pc'))");
        DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_status_check CHECK (status IN ('accepted', 'question', 'building', 'pr_open', 'done', 'rejected'))");
        DB::statement('ALTER TABLE reports ADD CONSTRAINT reports_pr_number_check CHECK (pr_number > 0)');
        DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_done_version_check CHECK (status <> 'done' OR version IS NOT NULL)");
        DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_rejected_reason_check CHECK (status <> 'rejected' OR rejection_reason IS NOT NULL)");

        Schema::create('report_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('report_id')->constrained('reports')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 8)->default('comment');
            $table->text('body');
            $table->timestampTz('created_at');

            $table->index(['report_id', 'created_at']);
        });
        DB::statement("ALTER TABLE report_comments ADD CONSTRAINT report_comments_kind_check CHECK (kind IN ('comment', 'status', 'choice'))");

        Schema::create('report_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('report_id')->constrained('reports')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 10);
            $table->char('label', 1)->nullable();
            $table->string('title', 80)->nullable();
            $table->string('artifact_url', 300)->nullable();
            $table->string('mime', 16);
            $table->integer('width');
            $table->integer('height');
            $table->integer('size');
            $table->text('content'); // base64 of the re-encoded image (PDO binds bytea poorly)
            $table->timestampTz('created_at');

            $table->index(['report_id', 'created_at']);
            $table->unique(['report_id', 'label']);
        });
        DB::statement("ALTER TABLE report_attachments ADD CONSTRAINT report_attachments_kind_check CHECK (kind IN ('screenshot', 'option'))");
        DB::statement("ALTER TABLE report_attachments ADD CONSTRAINT report_attachments_option_check CHECK ((kind = 'option') = (label IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('report_attachments');
        Schema::dropIfExists('report_comments');
        Schema::dropIfExists('reports');
    }
};
