<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Push\PushPreferences;
use App\Domains\Push\PushSubscription;
use App\Domains\Push\PushTopic;
use App\Domains\Push\SendPushJob;
use App\Domains\Report\OpenQuestionMail;
use App\Domains\Report\Report;
use App\Domains\Report\ReportBundleMail;
use App\Domains\Report\ReportNotices;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Domains\Report\TestRequestMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Bundled notices (ADR 0091): the first question or test is told at once, the rest of the next two hours in one notice.
 * The queue runs synchronously here, so a notice that is not kept is sent straight away.
 */
final class ReportNoticesTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private User $builder;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        Mail::fake();
        User::factory()->withTwoFactor()->create(['name' => 'Eigenaar', 'notify_questions' => false]);
        $this->member = User::factory()->member()->withTwoFactor()->create(['name' => 'Lid', 'email' => 'lid@example.com']);
        $this->builder = User::factory()->builder()->withTwoFactor()->create(['email' => 'bouwer@example.com']);
        $this->project = Project::findForApi(Project::query()->create(['name' => 'Project', 'status' => 'active'])->id);
        app(ProjectMembers::class)->sync($this->member->id, [$this->project->id]);
        app(ProjectMembers::class)->sync($this->builder->id, [$this->project->id]);
    }

    private function building(string $title): Report
    {
        $reports = app(Reports::class);
        $report = $reports->create($this->member, $this->project->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => $title, 'body' => 'Na opslaan gebeurt er niets.', 'page' => null, 'device' => null,
        ], []);

        return $reports->setStatus($this->builder, $report, ReportStatus::Building, null, null);
    }

    private function toTest(string $title): Report
    {
        return app(Reports::class)->setStatus($this->builder, $this->building($title), ReportStatus::Testing, null, null, ['instructions' => 'Sla op en kijk.', 'url' => null]);
    }

    private function ask(string $title): Report
    {
        $report = $this->building($title);
        app(Reports::class)->comment($this->builder, $report, 'Welke knop bedoel je?');

        return app(Reports::class)->setStatus($this->builder, $report->refresh(), ReportStatus::Question, null, null);
    }

    private function release(): void
    {
        $this->assertSame(0, Artisan::call('reports:send-notices'));
    }

    private function waiting(): int
    {
        return DB::table('report_notices')->where('user_id', $this->member->id)->count();
    }

    public function test_the_first_goes_out_at_once_and_the_rest_in_one_mail_after_two_hours(): void
    {
        $this->toTest('Eerste');
        Mail::assertSent(TestRequestMail::class, 1);

        $second = $this->toTest('Tweede <b>');
        $this->toTest('Derde');
        $this->ask('Vierde');
        Mail::assertSentCount(1);

        $this->travel(119)->minutes();
        $this->release();
        Mail::assertSentCount(1);

        $this->travel(1)->minutes();
        $this->release();
        Mail::assertSentCount(2);
        Mail::assertSent(ReportBundleMail::class, function (ReportBundleMail $mail) use ($second): bool {
            $html = $mail->render();

            return $mail->hasTo('lid@example.com')
                && $mail->envelope()->subject === 'Dashboard: 2 taken te testen, 1 vraag'
                && str_contains($html, "/projecten/{$this->project->id}/melding/{$second->id}")
                && str_contains($html, 'Tweede &lt;b&gt;') && str_contains($html, 'Vierde') && ! str_contains($html, 'Eerste')
                && str_contains($html, 'Antwoorden op deze mail kan niet');
        });
        $this->assertSame(0, $this->waiting());
    }

    public function test_a_bundle_opens_the_next_window_and_a_quiet_period_ends_it(): void
    {
        $this->toTest('Eerste');
        $this->toTest('Tweede');
        $this->toTest('Derde');
        $this->travel(2)->hours();
        $this->release();
        Mail::assertSentCount(2);

        $this->toTest('Vierde');
        Mail::assertSentCount(2);
        $this->travel(2)->hours();
        $this->release();
        Mail::assertSentCount(3);

        $this->travel(2)->hours();
        $this->toTest('Vijfde');
        Mail::assertSentCount(4);
    }

    public function test_what_was_judged_or_answered_meanwhile_drops_out(): void
    {
        $this->toTest('Eerste');
        $judged = $this->toTest('Tweede');
        $answered = $this->ask('Derde');
        $this->actingAs($this->member)->postJson("/api/reports/{$judged->id}/verdict", ['verdict' => 'approve', 'round' => 1, 'reason' => null])->assertOk();
        app(Reports::class)->comment($this->member, $answered->refresh(), 'De opslaanknop.');

        $this->travel(2)->hours();
        $this->release();
        Mail::assertSentCount(1);
        $this->assertSame(0, $this->waiting());

        // Nothing was sent, so no new window: the next one is told at once.
        $this->toTest('Vierde');
        Mail::assertSentCount(2);
    }

    public function test_one_question_left_is_the_ordinary_mail_that_can_be_answered(): void
    {
        $this->toTest('Eerste');
        $question = $this->ask('Tweede');
        Mail::assertNotSent(OpenQuestionMail::class);

        $this->travel(2)->hours();
        $this->release();

        Mail::assertNotSent(ReportBundleMail::class);
        Mail::assertSent(OpenQuestionMail::class, fn (OpenQuestionMail $mail): bool => $mail->code === $question->code && $mail->question === 'Welke knop bedoel je?');
    }

    public function test_a_second_round_of_the_same_task_waits_once(): void
    {
        $this->toTest('Eerste');
        $report = $this->toTest('Tweede');
        app(Reports::class)->setStatus($this->builder, $report, ReportStatus::Testing, null, null, ['instructions' => 'Nog een keer.', 'url' => null]);

        $this->assertSame(1, $this->waiting());
        $this->travel(2)->hours();
        $this->release();
        Mail::assertSent(TestRequestMail::class, fn (TestRequestMail $mail): bool => $mail->instructions === 'Nog een keer.');
    }

    public function test_a_blocked_user_or_one_without_the_project_gets_no_bundle(): void
    {
        $this->toTest('Eerste');
        $this->toTest('Tweede');
        $this->toTest('Derde');
        app(ProjectMembers::class)->sync($this->member->id, []);

        $this->travel(2)->hours();
        $this->release();
        Mail::assertSentCount(1);
        $this->assertSame(0, $this->waiting());
    }

    public function test_a_longer_bundle_takes_no_more_queries(): void
    {
        $items = [];
        $counts = [];
        foreach (range(1, 6) as $number) {
            $items[] = ['report_id' => $this->toTest('Taak '.$number)->id, 'kind' => 'testing'];
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertCount($number, app(ReportNotices::class)->open($this->member, $items));
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }
        $this->assertSame($counts[0], $counts[5]);
    }

    public function test_the_push_of_a_bundle_leaves_out_a_kind_that_is_switched_off(): void
    {
        $this->toTest('Eerste');
        foreach (['Tweede', 'Derde', 'Vierde', 'Vijfde'] as $title) {
            $this->toTest($title);
        }
        $this->ask('Zesde');
        $endpoint = 'https://fcm.googleapis.com/fcm/send/x';
        PushSubscription::query()->create(['user_id' => $this->member->id, 'endpoint' => $endpoint, 'endpoint_hash' => PushSubscription::hashOf($endpoint), 'p256dh' => 'p', 'auth' => 'a']);
        app(PushPreferences::class)->set($this->member, PushTopic::Questions, false);

        $this->travel(2)->hours();
        Queue::fake([SendPushJob::class]);
        $this->release();

        Queue::assertPushed(SendPushJob::class, 1);
        Queue::assertPushed(SendPushJob::class, fn (SendPushJob $job): bool => $job->message['title'] === '4 taken te testen'
            && $job->message['url'] === '/pwa/meldingen'
            && str_contains($job->message['body'], 'Tweede') && str_ends_with($job->message['body'], 'en nog 1'));
        Mail::assertSent(ReportBundleMail::class, fn (ReportBundleMail $mail): bool => $mail->envelope()->subject === 'Dashboard: 4 taken te testen, 1 vraag');
    }
}
