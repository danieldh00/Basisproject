<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Push\PushSubscription;
use App\Domains\Push\SendPushJob;
use App\Domains\Report\NotifyReporterOfQuestion;
use App\Domains\Report\OpenQuestionMail;
use App\Domains\Report\Report;
use App\Domains\Report\ReportPush;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

/**
 * Push for reports (ADR 0053): a new report for the owner, an open question for the recipient, and a push problem never
 * stops the report or the mail.
 */
final class ReportPushTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $builder;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create(['name' => 'Daniël']);
        $this->member = User::factory()->member()->withTwoFactor()->create(['name' => 'Compagnon', 'email' => 'compagnon@example.com']);
        $this->builder = User::factory()->builder()->withTwoFactor()->create(['name' => 'Bouwer', 'email' => 'bouwer@example.com']);
        $this->project = Project::findForApi(Project::query()->create(['name' => 'Project', 'status' => 'active'])->id);
        app(ProjectMembers::class)->sync($this->member->id, [$this->project->id]);
        app(ProjectMembers::class)->sync($this->builder->id, [$this->project->id]);
    }

    private function subscribe(User $user): void
    {
        PushSubscription::query()->create([
            'user_id' => $user->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$user->id,
            'endpoint_hash' => PushSubscription::hashOf('https://fcm.googleapis.com/fcm/send/'.$user->id),
            'p256dh' => 'p',
            'auth' => 'a',
        ]);
    }

    private function file(User $reporter): Report
    {
        return app(Reports::class)->create($reporter, $this->project->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => 'Knop werkt niet', 'body' => 'Na opslaan gebeurt er niets.', 'page' => null, 'device' => null,
        ], []);
    }

    private function ask(Report $report): Report
    {
        $reports = app(Reports::class);
        $reports->comment($this->builder, $report, 'Welke knop bedoel je?');

        return $reports->setStatus($this->builder, $report, ReportStatus::Question, null, null);
    }

    public function test_a_new_report_from_a_member_pushes_the_owner(): void
    {
        Queue::fake();
        $this->subscribe($this->owner);
        $this->file($this->member);
        Queue::assertPushed(SendPushJob::class, 1);
    }

    public function test_the_owner_filing_a_report_gets_no_push(): void
    {
        Queue::fake();
        $this->subscribe($this->owner);
        $this->file($this->owner);
        Queue::assertNotPushed(SendPushJob::class);
    }

    public function test_an_open_question_pushes_the_recipient(): void
    {
        Queue::fake();
        $this->subscribe($this->member);
        $report = $this->ask($this->file($this->member));
        Queue::fake();

        (new NotifyReporterOfQuestion($report->id, $this->member->id))->handle(app(Reports::class));

        Queue::assertPushed(SendPushJob::class, 1);
    }

    public function test_a_push_problem_leaves_the_question_mail_alone(): void
    {
        Queue::fake();
        $report = $this->ask($this->file($this->member));
        Mail::fake();
        /** @var ReportPush&MockInterface $push */
        $push = Mockery::mock(ReportPush::class);
        $push->shouldReceive('question')->andThrow(new RuntimeException('push down'));

        (new NotifyReporterOfQuestion($report->id, $this->member->id))->handle(app(Reports::class), $push);

        Mail::assertSent(OpenQuestionMail::class);
    }

    public function test_a_retry_for_the_mail_does_not_push_again(): void
    {
        Queue::fake();
        Mail::fake();
        $this->subscribe($this->member);
        $report = $this->ask($this->file($this->member));
        Queue::fake();

        $second = new FakeJob;
        $second->attempts = 2;
        (new NotifyReporterOfQuestion($report->id, $this->member->id))->setJob($second)->handle(app(Reports::class));

        Queue::assertNotPushed(SendPushJob::class);
        Mail::assertSent(OpenQuestionMail::class, 1);
    }
}
