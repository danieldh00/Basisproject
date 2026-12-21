<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Status monitor (ADR 0071): applications the dashboard checks every 15 minutes, either through a secured health API
 * (kind `health`, with urgent log entries) or as a plain URL that must answer with a status code (kind `http`).
 * Several monitors per project are possible. Checks are history for the uptime figures; incidents tie a problem to the ticket
 * (a task on the project's board) that was made for it, so a problem that keeps happening never makes a second ticket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80)->unique();
            $table->string('kind', 8);
            $table->string('url', 500);
            // Tickets go to this project's board and its members see the monitor; null = owner only, no tickets.
            $table->foreignUuid('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->boolean('enabled')->default(true);
            $table->smallInteger('expected_status')->default(200);
            // Lowest log level of a health API that becomes a ticket.
            $table->string('min_level', 10)->default('critical');
            // Who gets a mail on a change of state or a new ticket (at most 5, validated as addresses).
            $table->jsonb('notify_emails')->default('[]');
            $table->string('state', 8)->default('unknown');
            $table->smallInteger('failures')->default(0);
            $table->timestampTz('state_since')->nullable();
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestampTz('last_ok_at')->nullable();
            $table->smallInteger('last_status')->nullable();
            $table->integer('last_latency_ms')->nullable();
            $table->string('last_error', 32)->nullable();
            $table->string('app_version', 40)->nullable();
            // Sub-checks of the health API (name, status, detail), already validated and cut to size.
            $table->jsonb('details')->nullable();
            $table->string('log_cursor', 200)->nullable();
            $table->string('logs_error', 32)->nullable();
            $table->timestampsTz();
            $table->index('project_id');
        });
        DB::statement("ALTER TABLE monitors ADD CONSTRAINT monitors_kind_check CHECK (kind IN ('health', 'http'))");
        DB::statement("ALTER TABLE monitors ADD CONSTRAINT monitors_state_check CHECK (state IN ('unknown', 'up', 'degraded', 'down'))");
        DB::statement("ALTER TABLE monitors ADD CONSTRAINT monitors_url_check CHECK (url ~ '^https?://')");
        DB::statement("ALTER TABLE monitors ADD CONSTRAINT monitors_min_level_check CHECK (min_level IN ('error', 'critical', 'alert', 'emergency'))");
        DB::statement('ALTER TABLE monitors ADD CONSTRAINT monitors_expected_status_check CHECK (expected_status BETWEEN 100 AND 599)');

        // The token of a health API, encrypted with APP_KEY; only the queue decrypts it. Never in an API answer.
        Schema::create('monitor_credentials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('monitor_id')->unique()->constrained('monitors')->cascadeOnDelete();
            $table->text('token');
            $table->text('access_client_id')->nullable();
            $table->text('access_client_secret')->nullable();
            $table->string('token_hint', 4);
            $table->timestampsTz();
        });

        Schema::create('monitor_checks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('monitor_id')->constrained('monitors')->cascadeOnDelete();
            $table->timestampTz('checked_at');
            $table->boolean('ok');
            $table->string('state', 8);
            $table->smallInteger('status')->nullable();
            $table->integer('latency_ms')->nullable();
            $table->string('error', 32)->nullable();
            $table->index(['monitor_id', 'checked_at']);
        });

        Schema::create('monitor_incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('monitor_id')->constrained('monitors')->cascadeOnDelete();
            $table->string('kind', 4);
            $table->string('fingerprint', 40);
            $table->string('title', 200);
            $table->foreignUuid('task_id')->nullable()->constrained('project_tasks')->nullOnDelete();
            $table->integer('occurrences')->default(1);
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->index(['monitor_id', 'last_seen_at']);
        });
        DB::statement("ALTER TABLE monitor_incidents ADD CONSTRAINT monitor_incidents_kind_check CHECK (kind IN ('down', 'log'))");
        // One open incident per problem: the same log line or the same outage never opens a second one.
        DB::statement('CREATE UNIQUE INDEX monitor_incidents_open_unique ON monitor_incidents (monitor_id, kind, fingerprint) WHERE resolved_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_incidents');
        Schema::dropIfExists('monitor_checks');
        Schema::dropIfExists('monitor_credentials');
        Schema::dropIfExists('monitors');
    }
};
