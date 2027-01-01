<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Reports\CommentRequestTool;
use App\Domains\Mcp\Tools\Reports\GetRequestTool;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Push\PushSubscription;
use App\Domains\Push\SendPushJob;
use App\Domains\Report\MentionMail;
use App\Domains\Report\NotifyMentioned;
use App\Domains\Report\Report;
use App\Domains\Report\ReportComment;
use App\Domains\Report\ReportPush;
use App\Domains\Report\Reports;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Tagging someone with @name in a comment (ADR 0088): who can be tagged, what counts as a tag, and the push and mail. */
final class ReportMentionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $builder;

    private User $outsider;

    private Project $project;

    private Report $report;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->owner = User::factory()->withTwoFactor()->create(['name' => 'Eigenaar']);
        $this->member = User::factory()->member()->withTwoFactor()->create(['name' => 'Anna de Vries', 'email' => 'anna@example.com']);
        $this->builder = User::factory()->builder()->withTwoFactor()->create(['name' => 'Bouwer', 'email' => 'bouwer@example.com']);
        $this->outsider = User::factory()->member()->withTwoFactor()->create(['name' => 'Zonder', 'email' => 'zonder@example.com']);
        $this->project = Project::findForApi(Project::query()->create(['name' => 'Project', 'status' => 'active'])->id);
        app(ProjectMembers::class)->sync($this->member->id, [$this->project->id]);
        app(ProjectMembers::class)->sync($this->builder->id, [$this->project->id]);
        $this->report = app(Reports::class)->create($this->owner, $this->project->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => 'Knop werkt niet', 'body' => 'Na opslaan gebeurt er niets.', 'page' => null, 'device' => null,
        ], []);
    }

    /** @return list<string> names of who gets a notification job */
    private function notified(): array
    {
        $names = [];
        foreach (Queue::pushed(NotifyMentioned::class) as $job) {
            $this->assertInstanceOf(NotifyMentioned::class, $job);
            $names[] = User::query()->findOrFail($job->recipientId, ['id', 'name'])->name;
        }
        sort($names);

        return $names;
    }

    private function lastComment(): ReportComment
    {
        return ReportComment::query()->select(ReportComment::COLUMNS)->where('report_id', $this->report->id)->where('kind', 'comment')->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    private function runJob(User $recipient): void
    {
        (new NotifyMentioned($this->lastComment()->id, $recipient->id))->handle(app(Reports::class), app(ReportPush::class));
    }

    public function test_a_tag_notifies_the_member_and_comes_back_for_the_screen(): void
    {
        $this->actingAs($this->owner)->postJson('/api/reports/'.$this->report->id.'/comments', ['body' => 'Kijk jij even, @Anna de Vries?'])
            ->assertOk()
            ->assertJsonPath('data.comments.0.mentions', ['@Anna de Vries'])
            ->assertJsonPath('data.people', [['name' => 'Anna de Vries', 'you' => false], ['name' => 'Eigenaar', 'you' => true]]);

        $this->assertSame(['Anna de Vries'], $this->notified());
    }

    /** @return array<string, array{string, list<string>}> */
    public static function texts(): array
    {
        return [
            'first name' => ['@anna kijk even', ['Anna de Vries']],
            'twice is once' => ['@Anna en nog eens @Anna de Vries', ['Anna de Vries']],
            'in brackets with a comma' => ['(@Anna, graag)', ['Anna de Vries']],
            'yourself' => ['@Eigenaar', []],
            'mail address' => ['stuur naar info@anna.nl', []],
            'longer word' => ['@Annabel', []],
            'no access to the project' => ['@Zonder', []],
            'builder account' => ['@Bouwer', []],
            'no tag' => ['Anna kijkt even', []],
        ];
    }

    /** @param  list<string>  $expected */
    #[DataProvider('texts')]
    public function test_what_counts_as_a_tag(string $text, array $expected): void
    {
        app(Reports::class)->comment($this->owner, $this->report, $text);

        $this->assertSame($expected, $this->notified());
    }

    public function test_a_first_name_two_people_share_needs_the_full_name(): void
    {
        $other = User::factory()->member()->withTwoFactor()->create(['name' => 'Anna Bakker', 'email' => 'bakker@example.com']);
        app(ProjectMembers::class)->sync($other->id, [$this->project->id]);

        app(Reports::class)->comment($this->owner, $this->report, '@Anna kijk even');
        $this->assertSame([], $this->notified());

        app(Reports::class)->comment($this->owner, $this->report, '@Anna Bakker kijk even');
        $this->assertSame(['Anna Bakker'], $this->notified());
    }

    public function test_a_blocked_member_cannot_be_tagged(): void
    {
        $this->member->forceFill(['blocked_at' => now()])->save();

        $this->actingAs($this->owner)->postJson('/api/reports/'.$this->report->id.'/comments', ['body' => '@Anna'])
            ->assertOk()->assertJsonPath('data.people', [['name' => 'Eigenaar', 'you' => true]]);
        $this->assertSame([], $this->notified());
    }

    public function test_a_member_tags_the_owner_and_an_outsider_reaches_nothing(): void
    {
        $this->actingAs($this->outsider)->postJson('/api/reports/'.$this->report->id.'/comments', ['body' => '@Anna'])->assertNotFound();
        $this->assertSame([], $this->notified());

        $this->actingAs($this->member)->postJson('/api/reports/'.$this->report->id.'/comments', ['body' => '@Eigenaar klaar'])->assertOk();
        $this->assertSame(['Eigenaar'], $this->notified());
    }

    public function test_a_builder_tags_through_mcp_and_sees_who_can_be_tagged(): void
    {
        DashboardServer::actingAs($this->builder)->tool(GetRequestTool::class, ['request' => $this->report->code])->assertSee(['people', 'Anna de Vries']);
        DashboardServer::actingAs($this->builder)->tool(CommentRequestTool::class, ['request' => $this->report->code, 'comment' => '@Anna is dit goed?'])->assertOk();

        $this->assertSame(['Anna de Vries'], $this->notified());
    }

    public function test_the_job_sends_a_push_and_a_mail_with_the_comment_and_a_link(): void
    {
        PushSubscription::query()->create([
            'user_id' => $this->member->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/x',
            'endpoint_hash' => PushSubscription::hashOf('https://fcm.googleapis.com/fcm/send/x'),
            'p256dh' => 'p',
            'auth' => 'a',
        ]);
        app(Reports::class)->comment($this->owner, $this->report, '@Anna **Vraag**: kijk <b>even</b>');
        Mail::fake();

        $this->runJob($this->member);

        Queue::assertPushed(SendPushJob::class, fn (SendPushJob $job): bool => $job->message['title'] === 'Eigenaar heeft je getagd'
            && $job->message['url'] === '/pwa/meldingen/'.$this->report->id
            && str_contains($job->message['body'], '@Anna Vraag: kijk'));
        Mail::assertSent(MentionMail::class, function (MentionMail $mail): bool {
            $html = $mail->render();

            return $mail->hasTo('anna@example.com') && $mail->envelope()->subject === 'Dashboard: je bent getagd bij '.$this->report->code
                && str_contains($html, '<strong>Vraag</strong>: kijk &lt;b&gt;even&lt;/b&gt;')
                && str_contains($html, '/projecten/'.$this->project->id.'/melding/'.$this->report->id);
        });
    }

    public function test_the_mail_follows_the_switch_and_nothing_goes_out_after_losing_access(): void
    {
        app(Reports::class)->comment($this->owner, $this->report, '@Anna kijk even');
        Mail::fake();

        $this->member->forceFill(['notify_questions' => false])->save();
        $this->runJob($this->member);
        Mail::assertNothingSent();

        $this->member->forceFill(['notify_questions' => true])->save();
        app(ProjectMembers::class)->sync($this->member->id, []);
        $this->runJob($this->member);
        Mail::assertNothingSent();
    }
}
