<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Report\NotifyReporterOfQuestion;
use App\Domains\Report\OpenQuestionMail;
use App\Domains\Report\Report;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The reporter hears about an open question (ADR 0035): a counter next to Meldingen and a mail with the question and a
 * link to the card.
 */
final class ReportQuestionNoticeTest extends TestCase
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
        $this->builder = User::factory()->builder()->withTwoFactor()->create(['name' => 'AquaTech-bouwer', 'email' => 'bouwer@example.com']);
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

    private function ask(Report $report): Report
    {
        $reports = app(Reports::class);
        $reports->comment($this->builder, $report, 'Welke knop bedoel je?');

        return $reports->setStatus($this->builder, $report, ReportStatus::Question, null, null);
    }

    public function test_the_counter_shows_questions_waiting_for_the_reporter(): void
    {
        Queue::fake();
        $this->ask($this->file($this->member));
        $this->file($this->member);

        $this->actingAs($this->member)->getJson('/api/reports/waiting')->assertOk()->assertExactJson(['data' => ['count' => 1]]);
        $this->actingAs($this->owner)->getJson('/api/reports/waiting')->assertOk()->assertExactJson(['data' => ['count' => 0]]);

        // No longer shared: the question no longer counts.
        app(ProjectMembers::class)->sync($this->member->id, []);
        $this->actingAs($this->member)->getJson('/api/reports/waiting')->assertOk()->assertExactJson(['data' => ['count' => 0]]);
    }

    public function test_the_counter_needs_a_sign_in(): void
    {
        $this->getJson('/api/reports/waiting')->assertUnauthorized();
    }

    public function test_a_builder_gets_no_counter(): void
    {
        $this->actingAs($this->builder)->getJson('/api/reports/waiting')->assertForbidden();
    }

    public function test_a_question_queues_a_mail_for_the_reporter_and_the_owner(): void
    {
        Queue::fake();
        $this->ask($this->file($this->member));
        Queue::assertPushed(NotifyReporterOfQuestion::class, 2);
        Queue::assertPushed(NotifyReporterOfQuestion::class, fn (NotifyReporterOfQuestion $job): bool => $job->recipientId === $this->owner->id);
        Queue::assertPushed(NotifyReporterOfQuestion::class, fn (NotifyReporterOfQuestion $job): bool => $job->recipientId === $this->member->id);

        // An owner who is the reporter is mailed once.
        Queue::fake();
        $this->ask($this->file($this->owner));
        Queue::assertPushed(NotifyReporterOfQuestion::class, 1);

        // The owner asking himself a question on his own report mails nobody.
        Queue::fake();
        $own = $this->file($this->owner);
        app(Reports::class)->setStatus($this->owner, $own, ReportStatus::Question, null, null);
        Queue::assertNotPushed(NotifyReporterOfQuestion::class);
    }

    public function test_the_mail_has_the_question_and_a_link_to_the_card(): void
    {
        Mail::fake();
        $report = $this->ask($this->file($this->member));

        Mail::assertSent(OpenQuestionMail::class, function (OpenQuestionMail $mail) use ($report): bool {
            return $mail->hasTo('compagnon@example.com')
                && $mail->question === 'Welke knop bedoel je?'
                && $mail->askedBy === 'AquaTech-bouwer'
                && str_ends_with($mail->link, "/projecten/{$this->project->id}/melding/{$report->id}");
        });
    }

    public function test_the_mail_says_replying_works_only_when_the_microsoft_connection_is_active(): void
    {
        Mail::fake();
        $this->ask($this->file($this->member));
        Mail::assertSent(OpenQuestionMail::class, fn (OpenQuestionMail $mail): bool => ! $mail->canReplyByMail && str_contains($mail->render(), 'alleen in het dashboard'));

        MicrosoftConnection::query()->create([
            'tenant_id' => '00000000-0000-4000-8000-000000000001', 'client_id' => 'c', 'app_object_id' => 'o', 'service_principal_id' => 's',
            'client_secret' => 'x', 'mailbox' => 'box@dashboard.example', 'admin_address' => 'a@dashboard.example', 'stage' => MicrosoftConnection::STAGE_VERIFIED,
        ]);
        Mail::fake();
        $this->travel(2)->hours(); // past the bundling window (ADR 0091)
        $this->ask($this->file($this->member));
        Mail::assertSent(OpenQuestionMail::class, fn (OpenQuestionMail $mail): bool => $mail->canReplyByMail && str_contains($mail->render(), 'op deze mail antwoorden') && ! str_contains($mail->render(), 'alleen in het dashboard'));
    }

    public function test_nothing_is_sent_when_the_question_was_answered_or_the_reporter_left(): void
    {
        Queue::fake();
        $report = $this->ask($this->file($this->member));
        Mail::fake();

        app(Reports::class)->comment($this->member, $report->refresh(), 'De opslaanknop.');
        (new NotifyReporterOfQuestion($report->id))->handle(app(Reports::class));
        Mail::assertNothingSent();

        $report = $this->ask($report->refresh());
        $this->member->forceFill(['blocked_at' => now()])->save();
        (new NotifyReporterOfQuestion($report->id))->handle(app(Reports::class));
        Mail::assertNothingSent();
    }

    public function test_the_mail_waits_a_minute_and_takes_a_question_written_after_the_status(): void
    {
        Queue::fake();
        $reports = app(Reports::class);
        $report = $this->file($this->member);
        $reports->setStatus($this->builder, $report, ReportStatus::Question, null, null);
        Queue::assertPushed(NotifyReporterOfQuestion::class, fn (NotifyReporterOfQuestion $job): bool => $job->delay !== null);

        // The builder posts the question just after the status change; the delayed job picks it up.
        $reports->comment($this->builder, $report->refresh(), 'Welke knop bedoel je?');
        Mail::fake();
        (new NotifyReporterOfQuestion($report->id))->handle($reports);
        Mail::assertSent(OpenQuestionMail::class, fn (OpenQuestionMail $mail): bool => $mail->question === 'Welke knop bedoel je?');
    }

    public function test_nothing_is_sent_to_a_reporter_who_no_longer_sees_the_project_or_was_deleted(): void
    {
        Queue::fake();
        $report = $this->ask($this->file($this->member));
        Mail::fake();

        app(ProjectMembers::class)->sync($this->member->id, []);
        (new NotifyReporterOfQuestion($report->id))->handle(app(Reports::class));
        Mail::assertNothingSent();

        app(ProjectMembers::class)->sync($this->member->id, [$this->project->id]);
        $this->member->forceFill(['deleted_at' => now()])->save();
        (new NotifyReporterOfQuestion($report->id))->handle(app(Reports::class));
        Mail::assertNothingSent();
    }

    public function test_the_owner_gets_the_mail_for_a_question_on_a_member_report(): void
    {
        Mail::fake();
        $this->ask($this->file($this->member));

        Mail::assertSent(OpenQuestionMail::class, 2);
        Mail::assertSent(OpenQuestionMail::class, fn (OpenQuestionMail $mail): bool => $mail->hasTo($this->owner->email));
    }

    public function test_a_user_who_switched_the_mail_off_gets_none(): void
    {
        Queue::fake();
        $report = $this->ask($this->file($this->member));
        $this->owner->forceFill(['notify_questions' => false])->save();
        Mail::fake();

        (new NotifyReporterOfQuestion($report->id, $this->owner->id))->handle(app(Reports::class));
        Mail::assertNothingSent();
        (new NotifyReporterOfQuestion($report->id, $this->member->id))->handle(app(Reports::class));
        Mail::assertSent(OpenQuestionMail::class, 1);
    }

    public function test_a_user_reads_and_sets_their_own_switch(): void
    {
        $this->actingAs($this->member)->getJson('/api/account/notifications')->assertOk()->assertExactJson(['data' => ['notify_questions' => true, 'reply_by_mail' => false]]);
        $this->actingAs($this->member)->putJson('/api/account/notifications', ['notify_questions' => false])->assertOk()->assertExactJson(['data' => ['notify_questions' => false, 'reply_by_mail' => false]]);
        $this->assertFalse($this->member->refresh()->notify_questions);
        $this->assertTrue($this->owner->refresh()->notify_questions);
        $this->actingAs($this->member)->putJson('/api/account/notifications', ['notify_questions' => 'x'])->assertUnprocessable();
    }

    public function test_the_switch_needs_a_sign_in(): void
    {
        $this->putJson('/api/account/notifications', ['notify_questions' => true])->assertUnauthorized();
    }
}
