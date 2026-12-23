<?php

namespace Tests\Feature\Domains\Microsoft;

use App\Domains\Microsoft\InboundMail;
use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Report\Report;
use App\Domains\Report\ReportComment;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use ArrayObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Replies by mail become reactions (ADR 0045): only from the login address of an active owner or member, vouched for
 * by Microsoft, for one report that person may see. Everything else is dropped without a trace of its content.
 */
final class InboundMailPollerTest extends TestCase
{
    use RefreshDatabase;

    private const string MAILBOX = 'dashboard@dashboard.example';

    private User $owner;

    private User $member;

    private Report $report;

    /** @var list<array<string, mixed>> */
    private array $inbox = [];

    /** @var list<string> Graph ids that were marked as read */
    private array $read = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->owner = User::factory()->withTwoFactor()->create(['email' => 'Daniel@live.nl']);
        $this->member = User::factory()->member()->withTwoFactor()->create(['email' => 'compagnon@example.com']);
        $project = Project::findForApi(Project::query()->create(['name' => 'AquaTech', 'status' => 'active'])->id);
        app(ProjectMembers::class)->sync($this->member->id, [$project->id]);
        $this->report = app(Reports::class)->create($this->member, $project->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => 'Knop werkt niet', 'body' => 'Na opslaan gebeurt er niets.', 'page' => null, 'device' => null,
        ], []);
        MicrosoftConnection::query()->create([
            'tenant_id' => 'tenant-1', 'client_id' => 'client-1', 'app_object_id' => 'obj-1', 'service_principal_id' => 'sp-1',
            'client_secret' => 'secret-1', 'mailbox' => self::MAILBOX, 'admin_address' => 'admin@dashboard.example', 'stage' => MicrosoftConnection::STAGE_VERIFIED,
        ]);
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'tok', 'expires_in' => 3599]);
            }
            if ($request->method() === 'PATCH') {
                $parts = explode('/messages/', $request->url());
                $this->read[] = end($parts);

                return Http::response([]);
            }

            return Http::response(['value' => $this->inbox]);
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function mail(string $id, array $overrides = []): array
    {
        /** @var array<string, mixed> $mail */
        $mail = array_replace_recursive([
            'id' => $id,
            'internetMessageId' => "<{$id}@example>",
            'subject' => 'RE: Dashboard: vraag over TAK-'.str_pad((string) $this->report->number, 4, '0', STR_PAD_LEFT),
            'receivedDateTime' => '2026-12-10T19:00:00Z',
            'from' => ['emailAddress' => ['address' => 'daniel@live.nl']],
            'sender' => ['emailAddress' => ['address' => 'daniel@live.nl']],
            'uniqueBody' => ['content' => "Optie 2 graag.\n\nVan: Dashboard\nWelke knop?"],
            'internetMessageHeaders' => [['name' => 'Authentication-Results', 'value' => 'dmarc=pass action=none header.from=live.nl']],
        ], $overrides);

        return $mail;
    }

    private function poll(): void
    {
        $exit = Artisan::call('mail:poll');
        $this->assertSame(0, $exit);
    }

    private function lines(): int
    {
        return ReportComment::query()->where('report_id', $this->report->id)->where('via', 'mail')->count();
    }

    public function test_a_verified_reply_of_the_owner_becomes_a_comment_via_mail(): void
    {
        $this->inbox = [$this->mail('m1')];

        $this->poll();

        $comment = ReportComment::query()->where('report_id', $this->report->id)->where('via', 'mail')->first();
        $this->assertNotNull($comment);
        $this->assertSame('Optie 2 graag.', $comment->body);
        $this->assertSame($this->owner->id, $comment->user_id);
        $this->assertSame(['m1'], $this->read);
        $this->assertSame('accepted', InboundMail::query()->where('message_id', '<m1@example>')->value('result'));
        $this->assertNotNull(MicrosoftConnection::query()->value('last_polled_at'));
    }

    public function test_the_same_mail_is_never_a_second_comment(): void
    {
        $this->inbox = [$this->mail('m1')];

        $this->poll();
        $this->poll();

        $this->assertSame(1, $this->lines());
        $this->assertSame(['m1', 'm1'], $this->read);
    }

    public function test_an_answer_by_mail_to_an_open_question_puts_the_report_back_to_accepted(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create();
        app(ProjectMembers::class)->sync($builder->id, [$this->report->project_id]);
        $reports = app(Reports::class);
        $reports->comment($builder, $this->report, 'Welke knop bedoel je?');
        $reports->setStatus($builder, $this->report, ReportStatus::Question, null, null);
        $this->inbox = [$this->mail('m1', ['from' => ['emailAddress' => ['address' => 'compagnon@example.com']], 'sender' => ['emailAddress' => ['address' => 'compagnon@example.com']], 'internetMessageHeaders' => [['name' => 'Authentication-Results', 'value' => 'dmarc=pass header.from=example.com']]])];

        $this->poll();

        $this->assertSame(ReportStatus::Accepted, Report::query()->select(Report::COLUMNS)->findOrFail($this->report->id)->status);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function droppedMails(): array
    {
        return [
            'not vouched for' => [['internetMessageHeaders' => [['name' => 'Authentication-Results', 'value' => 'dmarc=fail header.from=live.nl']]], 'auth_failed'],
            'no verdict at all' => [['internetMessageHeaders' => [['name' => 'X-Other', 'value' => '1']]], 'auth_failed'],
            'sent on behalf of another' => [['sender' => ['emailAddress' => ['address' => 'iemand@example.com']]], 'auth_failed'],
            'a stranger' => [['from' => ['emailAddress' => ['address' => 'vreemde@example.com']], 'sender' => ['emailAddress' => ['address' => 'vreemde@example.com']]], 'unknown_sender'],
            'an out-of-office' => [['internetMessageHeaders' => [['name' => 'Auto-Submitted', 'value' => 'auto-replied'], ['name' => 'Authentication-Results', 'value' => 'dmarc=pass header.from=live.nl']]], 'auto_reply'],
            'no report code' => [['subject' => 'Hallo'], 'no_report'],
            'two report codes' => [['subject' => 'TAK-0001 TAK-0002'], 'ambiguous'],
            'a report that does not exist' => [['subject' => 'TAK-9999'], 'no_access'],
            'only quoted text' => [['uniqueBody' => ['content' => "Van: Dashboard\nWelke knop?"]], 'empty'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('droppedMails')]
    public function test_other_mail_is_dropped_and_marked_read(array $overrides, string $result): void
    {
        $this->inbox = [$this->mail('m1', $overrides)];
        $this->poll();

        $this->assertSame(0, $this->lines());
        $this->assertSame($result, InboundMail::query()->value('result'));
        $this->assertSame(['m1'], $this->read);
    }

    public function test_a_member_cannot_reply_to_a_report_outside_their_projects(): void
    {
        app(ProjectMembers::class)->sync($this->member->id, []);
        $this->inbox = [$this->mail('m1', ['from' => ['emailAddress' => ['address' => 'compagnon@example.com']], 'sender' => ['emailAddress' => ['address' => 'compagnon@example.com']], 'internetMessageHeaders' => [['name' => 'Authentication-Results', 'value' => 'dmarc=pass header.from=example.com']]])];

        $this->poll();

        $this->assertSame(0, $this->lines());
        $this->assertSame('no_access', InboundMail::query()->value('result'));
    }

    public function test_a_blocked_account_and_a_builder_are_strangers(): void
    {
        $this->owner->forceFill(['blocked_at' => now()])->save();
        $this->inbox = [$this->mail('m1')];

        $this->poll();

        $this->assertSame('unknown_sender', InboundMail::query()->value('result'));
    }

    public function test_nothing_happens_before_the_connection_is_verified(): void
    {
        MicrosoftConnection::query()->update(['stage' => MicrosoftConnection::STAGE_MAILBOX]);
        $this->inbox = [$this->mail('m1')];

        $this->poll();

        Http::assertNothingSent();
        $this->assertSame(0, InboundMail::query()->count());
    }

    public function test_a_failing_mailbox_read_is_logged_and_does_nothing(): void
    {
        Http::fake(fn (Request $request) => str_contains($request->url(), 'login.microsoftonline.com')
            ? Http::response(['access_token' => 'tok', 'expires_in' => 3599])
            : Http::response(['error' => ['code' => 'ErrorAccessDenied']], 403));

        $this->poll();

        $this->assertSame(0, InboundMail::query()->count());
    }

    public function test_old_verdicts_are_forgotten_after_90_days(): void
    {
        InboundMail::query()->create(['message_id' => '<old@example>', 'result' => 'no_report', 'received_at' => now()->subDays(100)]);
        InboundMail::query()->where('message_id', '<old@example>')->update(['created_at' => now()->subDays(91)]);

        $this->poll();

        $this->assertSame(0, InboundMail::query()->count());
    }

    public function test_a_mail_that_fails_does_not_hold_up_the_rest_and_leaves_nothing_half(): void
    {
        $this->inbox = [$this->mail('m1'), $this->mail('m2')];
        $broken = new ArrayObject(['<m1@example>' => true]);
        InboundMail::creating(static function (InboundMail $mail) use ($broken): void {
            if (isset($broken[$mail->message_id])) {
                throw new RuntimeException('database');
            }
        });

        $this->poll();
        // The first mail left no reaction and is still unread; the second one is done.
        $this->assertSame(1, $this->lines());
        $this->assertSame(['m2'], $this->read);

        $broken->exchangeArray([]);
        $this->inbox = [$this->mail('m1')];
        $this->poll();
        $this->assertSame(2, $this->lines());
        $this->assertSame(['m2', 'm1'], $this->read);
    }
}
