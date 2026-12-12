<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Report\NotifyReporterOfQuestion;
use App\Domains\Report\Report;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Migration 0028: one-off catch-up of the open-question mails that only reached the log. */
final class ResendMissedQuestionMailsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $builder;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->member = User::factory()->member()->withTwoFactor()->create();
        $this->builder = User::factory()->builder()->withTwoFactor()->create();
        $this->project = Project::findForApi(Project::query()->create(['name' => 'AquaTech', 'status' => 'active'])->id);
        app(ProjectMembers::class)->sync($this->member->id, [$this->project->id]);
        app(ProjectMembers::class)->sync($this->builder->id, [$this->project->id]);
    }

    private function file(User $reporter): Report
    {
        return app(Reports::class)->create($reporter, $this->project->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => 'Knop werkt niet', 'body' => 'Na opslaan gebeurt er niets.', 'page' => null, 'device' => null,
        ], []);
    }

    private function ask(Report $report, User $asker): void
    {
        app(Reports::class)->setStatus($asker, $report, ReportStatus::Question, null, 'Welke knop bedoel je?');
    }

    private function migrate(): void
    {
        $migration = require database_path('migrations/0028_resend_missed_question_mails.php');
        if (! is_object($migration) || ! method_exists($migration, 'up')) {
            $this->fail('Migration 0028 has no up().');
        }
        $migration->up();
    }

    /** @return list<string> recipient ids of the queued jobs for this report */
    private function runMigration(Report $report): array
    {
        Queue::fake();
        $this->migrate();
        $recipients = [];
        Queue::assertPushed(NotifyReporterOfQuestion::class, function (NotifyReporterOfQuestion $job) use ($report, &$recipients): bool {
            if ($job->reportId === $report->id && $job->recipientId !== null) {
                $recipients[] = $job->recipientId;
            }

            return true;
        });

        return $recipients;
    }

    public function test_queues_reporter_and_owner_for_an_open_question(): void
    {
        $report = $this->file($this->member);
        $this->ask($report, $this->builder);

        $recipients = $this->runMigration($report);
        sort($recipients);
        $expected = [$this->member->id, $this->owner->id];
        sort($expected);

        $this->assertSame($expected, $recipients);
    }

    public function test_skips_the_one_who_opened_the_question(): void
    {
        $report = $this->file($this->member);
        $this->ask($report, $this->owner);

        $this->assertSame([$this->member->id], $this->runMigration($report));
    }

    public function test_reporter_who_is_the_owner_gets_one_job(): void
    {
        $report = $this->file($this->owner);
        $this->ask($report, $this->builder);

        $this->assertSame([$this->owner->id], $this->runMigration($report));
    }

    public function test_other_statuses_queue_nothing(): void
    {
        $this->file($this->member);

        Queue::fake();
        $this->migrate();

        Queue::assertNothingPushed();
    }
}
