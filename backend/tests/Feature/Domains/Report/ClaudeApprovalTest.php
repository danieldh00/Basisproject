<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Audit\AuditEntry;
use App\Domains\Mcp\BuilderTokens\BuilderAccessToken;
use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Reports\ApproveRequestTool;
use App\Domains\Mcp\Tools\Reports\CommentRequestTool;
use App\Domains\Mcp\Tools\Reports\GetRequestTool;
use App\Domains\Mcp\Tools\Reports\ListOpenRequestsTool;
use App\Domains\Mcp\Tools\UpdateProjectTool;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Report\ClaudeApprovalMail;
use App\Domains\Report\NotifyOfClaudeApproval;
use App\Domains\Report\Report;
use App\Domains\Report\ReportBundleMail;
use App\Domains\Report\ReportComment;
use App\Domains\Report\ReportException;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Domains\Report\SendReportBundle;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse as HttpTestResponse;
use Laravel\Mcp\Server\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** Claude approves what it tested itself (ADR 0094): the switch per project, who may, and how a person takes it back. */
final class ClaudeApprovalTest extends TestCase
{
    use RefreshDatabase;

    private const string REPORT = 'Opgeslagen op de testomgeving op 1440 en 375 px: de melding verschijnt en blijft na herladen.';

    private User $owner;

    private User $member;

    private User $tester;

    private User $builder;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->owner = User::factory()->withTwoFactor()->create(['name' => 'Daniël']);
        $this->member = User::factory()->member()->withTwoFactor()->create(['name' => 'Melder', 'email' => 'melder@example.com']);
        $this->tester = User::factory()->member()->withTwoFactor()->create(['name' => 'Tester', 'email' => 'tester@example.com']);
        $this->builder = User::factory()->builder()->withTwoFactor()->create(['name' => 'Bouwer', 'email' => 'bouwer@example.com']);
        $this->project = $this->makeProject('Webshop', true);
        foreach ([$this->member, $this->tester, $this->builder] as $user) {
            app(ProjectMembers::class)->sync($user->id, [$this->project->id]);
        }
        app(ProjectMembers::class)->syncTester($this->tester->id, [$this->project->id]);
    }

    private function makeProject(string $name, bool $allowed): Project
    {
        $project = Project::query()->create(['name' => $name, 'status' => 'active']);
        DB::table('projects')->where('id', $project->id)->update(['claude_may_approve' => $allowed]);

        return Project::findForApi($project->id);
    }

    private function building(?Project $project = null): Report
    {
        $reports = app(Reports::class);
        $report = $reports->create($this->owner, ($project ?? $this->project)->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => 'Knop werkt niet', 'body' => 'Na opslaan gebeurt er niets.', 'page' => null, 'device' => null,
        ], []);
        DB::table('project_tasks')->where('id', $report->id)->update(['reporter_id' => $this->member->id]);

        return $reports->setStatus($this->owner, $report, ReportStatus::Building, null, null);
    }

    private function toTest(?Report $report = null): Report
    {
        return app(Reports::class)->setStatus($this->owner, $report ?? $this->building(), ReportStatus::Testing, null, null, ['instructions' => 'Sla op en kijk.', 'url' => null]);
    }

    private function fresh(Report $report): Report
    {
        return Report::query()->select(Report::COLUMNS)->findOrFail($report->id);
    }

    /** @param  array<string, mixed>  $arguments */
    private function approve(User $user, Report $report, array $arguments = []): TestResponse
    {
        return DashboardServer::actingAs($user)->tool(ApproveRequestTool::class, [
            'request' => $report->code, 'test_report' => self::REPORT, 'not_tested' => 'Niet op een echte telefoon.', ...$arguments,
        ]);
    }

    /** In the SPA: an MCP call or an earlier user may have left another guard behind. */
    private function signIn(User $user): self
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);

        return $this->actingAs($user);
    }

    /** @return HttpTestResponse<Response> */
    private function verdict(User $user, Report $report, string $verdict, int $round = 1): HttpTestResponse
    {
        return $this->signIn($user)->postJson("/api/reports/{$report->id}/verdict", ['verdict' => $verdict, 'round' => $round, 'reason' => $verdict === 'reject' ? 'Doet niets.' : null]);
    }

    /** @return HttpTestResponse<Response> */
    private function withdraw(User $user, Report $report): HttpTestResponse
    {
        return $this->signIn($user)->deleteJson("/api/reports/{$report->id}/approval");
    }

    private function assertRefused(Report $report, string $reason): void
    {
        $this->assertNull($this->fresh($report)->approved_at);
        $entry = AuditEntry::query()->where('event', 'mcp.report_approval_refused')->orderByDesc('occurred_at')->orderByDesc('id')->firstOrFail();
        $this->assertSame($reason, $entry->context['reason'] ?? null);
        $this->assertSame($report->code, $entry->context['code'] ?? null);
        Queue::assertNotPushed(NotifyOfClaudeApproval::class);
    }

    public function test_a_builder_approves_with_a_report_and_everyone_who_judges_is_told(): void
    {
        $this->freezeSecond();
        $report = $this->toTest();

        $this->approve($this->builder, $report, ['tested_commit' => 'abc1234', 'round' => 1])->assertOk()->assertHasNoErrors()
            ->assertSee(['"already_approved":false', '"approved_via":"mcp"', '"connection_account":"Bouwer"']);

        $stored = $this->fresh($report);
        $this->assertSame(ReportStatus::Testing, $stored->status);
        $this->assertSame($this->builder->id, $stored->approved_by);
        $this->assertTrue($stored->approved_at?->equalTo(now()));
        $comment = ReportComment::query()->select(ReportComment::COLUMNS)->findOrFail($stored->approval_comment_id);
        $this->assertSame('mcp', $comment->via);
        $this->assertStringContainsString(self::REPORT, $comment->body);
        $this->assertStringContainsString('Niet op een echte telefoon.', $comment->body);
        $this->assertStringContainsString('abc1234', $comment->body);
        $this->assertDatabaseHas('report_comments', ['report_id' => $report->id, 'kind' => 'status', 'body' => 'Akkoord van de test.']);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.report_approved', 'user_id' => $this->builder->id]);
        foreach ([$this->member, $this->tester] as $recipient) {
            Queue::assertPushed(NotifyOfClaudeApproval::class, fn (NotifyOfClaudeApproval $job): bool => $job->recipientId === $recipient->id);
        }
        Queue::assertPushed(NotifyOfClaudeApproval::class, 2);
        $this->actingAs($this->tester)->getJson('/api/reports/waiting')->assertExactJson(['data' => ['count' => 0]]);
    }

    public function test_the_account_of_the_owner_approves_too_and_the_dashboard_shows_it(): void
    {
        $report = $this->toTest();
        $this->approve($this->owner, $report, ['not_tested' => 'nothing'])->assertOk()->assertHasNoErrors();

        $this->signIn($this->tester)->getJson("/api/reports/{$report->id}")->assertOk()
            ->assertJsonPath('data.approval.approved_via', 'mcp')
            ->assertJsonPath('data.approval.connection_account', 'Daniël')
            ->assertJsonPath('data.approval.test_report_comment_id', $this->fresh($report)->approval_comment_id)
            ->assertJsonPath('data.may_withdraw', true);
        $this->signIn($this->member)->getJson("/api/reports/{$report->id}")->assertJsonPath('data.may_withdraw', false);
    }

    public function test_the_setting_is_off_by_default_and_then_refuses(): void
    {
        $plain = Project::findForApi(Project::query()->create(['name' => 'Ander', 'status' => 'active'])->id);
        $this->assertFalse($plain->claude_may_approve);
        $report = $this->toTest($this->building($plain));

        $this->approve($this->owner, $report)->assertHasErrors();
        $this->assertRefused($report, 'mcp_approval_off');
    }

    public function test_a_reporter_does_not_have_the_tool_and_the_attempt_is_logged(): void
    {
        $report = $this->toTest();

        foreach ([$this->member, $this->tester] as $user) {
            $this->approve($user, $report)->assertHasErrors();
            $this->assertRefused($report, 'mcp_approval_role');
            // The service refuses on its own as well.
            try {
                app(Reports::class)->approveThroughMcp($user, $report, self::REPORT, 'nothing', null, null);
                $this->fail('Must not approve.');
            } catch (ReportException $exception) {
                $this->assertSame('mcp_approval_role', $exception->key);
            }
        }
        $this->assertSame(2, AuditEntry::query()->where('event', 'mcp.report_approval_refused')->count());
    }

    public function test_a_builder_cannot_approve_in_a_project_they_do_not_see(): void
    {
        $report = $this->toTest($this->building($this->makeProject('Elders', true)));

        $this->approve($this->builder, $report)->assertHasErrors();
        $this->assertRefused($report, 'not_found');

        $this->expectExceptionObject(new ReportException('not_found'));
        app(Reports::class)->approveThroughMcp($this->builder, $report, self::REPORT, 'nothing', null, null);
    }

    /** @return iterable<string, array{0: string}> */
    public static function otherStatuses(): iterable
    {
        foreach (['accepted', 'question', 'building', 'pr_open', 'done', 'rejected'] as $status) {
            yield $status => [$status];
        }
    }

    #[DataProvider('otherStatuses')]
    public function test_every_other_status_is_refused_by_name(string $status): void
    {
        $report = $this->toTest();
        DB::table('project_tasks')->where('id', $report->id)->update([
            'status' => $status, 'version' => $status === 'done' ? '1.0.0' : null, 'rejection_reason' => $status === 'rejected' ? 'Bestaat al.' : null,
        ]);

        $this->approve($this->builder, $report)->assertHasErrors()->assertSee('"'.$status.'"');
        $this->assertRefused($report, 'mcp_approval_status');
    }

    /** @return iterable<string, array{0: array<string, mixed>}> */
    public static function badInput(): iterable
    {
        yield 'no report' => [['test_report' => null]];
        yield 'short report' => [['test_report' => 'Werkt.']];
        yield 'padded report' => [['test_report' => 'Werkt.'.str_repeat(' ', 60)]];
        yield 'not tested left out' => [['not_tested' => '']];
        yield 'no commit' => [['tested_commit' => 'master']];
    }

    /** @param  array<string, mixed>  $arguments */
    #[DataProvider('badInput')]
    public function test_a_report_is_required(array $arguments): void
    {
        $report = $this->toTest();

        $this->approve($this->builder, $report, $arguments)->assertHasErrors();
        $this->assertRefused($report, 'invalid_input');
    }

    public function test_the_round_claude_tested_must_still_be_the_current_one(): void
    {
        $report = $this->toTest($this->toTest());

        $this->approve($this->builder, $report, ['round' => 1])->assertHasErrors();
        $this->assertRefused($report, 'test_changed');
        $this->approve($this->builder, $report, ['round' => 2])->assertHasNoErrors();
    }

    public function test_after_not_good_claude_waits_for_a_new_test_round(): void
    {
        $report = $this->toTest();
        $this->verdict($this->tester, $report, 'reject')->assertOk();

        $this->approve($this->builder, $report)->assertHasErrors()->assertSee('"accepted"');
        $this->assertRefused($report, 'refused_by_person');
        $building = app(Reports::class)->setStatus($this->owner, $this->fresh($report), ReportStatus::Building, null, null);
        $this->approve($this->builder, $report)->assertHasErrors();
        $this->assertRefused($report, 'refused_by_person');

        $this->toTest($building);
        $this->approve($this->builder, $report)->assertHasNoErrors();
        $this->assertNotNull($this->fresh($report)->approved_at);
    }

    public function test_approving_twice_returns_the_first_approval(): void
    {
        $report = $this->toTest();
        $this->approve($this->builder, $report)->assertHasNoErrors();
        $first = $this->fresh($report);
        $lines = ReportComment::query()->where('report_id', $report->id)->count();

        $this->travel(5)->minutes();
        $this->approve($this->owner, $report)->assertHasNoErrors()->assertSee(['"already_approved":true', 'Bouwer', (string) $first->approved_at?->toIso8601String()]);

        $this->assertEquals($first->getAttributes(), $this->fresh($report)->getAttributes());
        $this->assertSame($lines, ReportComment::query()->where('report_id', $report->id)->count());
        Queue::assertPushed(NotifyOfClaudeApproval::class, 2);
    }

    public function test_an_approval_of_a_person_is_left_as_it_is(): void
    {
        $report = $this->toTest();
        $this->verdict($this->member, $report, 'approve')->assertOk();

        $this->approve($this->builder, $report)->assertHasNoErrors()->assertSee(['"already_approved":true', '"approved_via":"dashboard"', 'Melder']);
        $this->assertSame($this->member->id, $this->fresh($report)->approved_by);
    }

    public function test_the_owner_and_a_tester_withdraw_and_claude_cannot_approve_that_round_again(): void
    {
        foreach ([$this->owner, $this->tester] as $user) {
            $report = $this->toTest();
            $this->approve($this->builder, $report)->assertHasNoErrors();
            $this->withdraw($this->member, $report)->assertForbidden()->assertJsonPath('code', 'withdraw_not_allowed');
            $this->withdraw($this->builder, $report)->assertForbidden();

            $this->withdraw($user, $report)->assertOk()
                ->assertJsonPath('data.status', 'te testen')
                ->assertJsonPath('data.approval', ['state' => 'waiting', 'approved_by' => null, 'approved_at' => null, 'approved_via' => null, 'connection_account' => null, 'test_report_comment_id' => null]);

            $stored = $this->fresh($report);
            $this->assertNull($stored->approved_by);
            $this->assertNull($stored->approved_at);
            $this->assertNull($stored->approved_via);
            $this->assertNull($stored->approval_comment_id);
            $this->assertDatabaseHas('audit_log', ['event' => 'reports.approval_withdrawn', 'user_id' => $user->id]);
            $this->withdraw($user, $report)->assertUnprocessable()->assertJsonPath('code', 'no_approval');
            $this->approve($this->builder, $report)->assertHasErrors();
            $this->assertNull($this->fresh($report)->approved_at);
            // A person still can.
            $this->verdict($this->member, $report, 'approve')->assertOk();
        }
    }

    public function test_an_approval_with_the_button_can_be_withdrawn_but_not_once_it_is_done(): void
    {
        $report = $this->toTest();
        $this->verdict($this->member, $report, 'approve')->assertOk();
        $this->withdraw($this->owner, $report)->assertOk();
        $this->verdict($this->member, $report, 'approve')->assertOk();
        app(Reports::class)->setStatus($this->owner, $this->fresh($report), ReportStatus::Done, '1.0.0', null);

        $this->withdraw($this->owner, $report)->assertUnprocessable()->assertJsonPath('code', 'no_approval');
        $this->assertNotNull($this->fresh($report)->approved_at);
    }

    public function test_the_ai_connection_cannot_withdraw(): void
    {
        $report = $this->toTest();
        $this->approve($this->builder, $report)->assertHasNoErrors();

        $this->expectExceptionObject(new ReportException('verdict_dashboard_only'));
        app(Reports::class)->withdrawApproval($this->owner->withAccessToken(new BuilderAccessToken('00000000-0000-0000-0000-000000000000')), $report);
    }

    /** The external release gate reads this answer: every field that was there keeps its name, type and value. */
    public function test_the_answers_stay_compatible_for_the_release_gate(): void
    {
        $person = $this->toTest();
        $this->verdict($this->member, $person, 'approve')->assertOk();
        // As written by the release before this one.
        DB::table('project_tasks')->where('id', $person->id)->update(['approved_via' => null]);
        $claude = $this->toTest();
        $this->approve($this->builder, $claude)->assertHasNoErrors();
        $waiting = $this->toTest();
        $keys = ['id', 'project_id', 'code', 'project', 'type', 'priority', 'status', 'reported', 'title', 'github_issue_number', 'page', 'device', 'pr', 'version', 'rejection_reason', 'created_at', 'updated_at', 'approval', 'comments', 'mine', 'reporter', 'waiting_on'];

        $list = collect(app(Reports::class)->list($this->builder, [ReportStatus::Testing], null, null))->keyBy('code');
        foreach ([[$person, 'approved', 'Melder', 'dashboard', null], [$claude, 'approved', 'Bouwer', 'mcp', 'Bouwer'], [$waiting, 'waiting', null, null, null]] as [$report, $state, $by, $via, $account]) {
            $row = $list[$report->code] ?? [];
            $this->assertSame($keys, array_keys($row));
            $approval = $row['approval'];
            $this->assertIsArray($approval);
            $this->assertSame(['state' => $state, 'approved_by' => $by, 'approved_at' => $this->fresh($report)->approved_at?->toIso8601String()], array_slice($approval, 0, 3));
            $this->assertSame($via, $approval['approved_via']);
            $this->assertSame($account, $approval['connection_account']);
            $this->assertSame($approval, app(Reports::class)->detail($report->refresh(), $this->builder)['approval']);
        }
        DashboardServer::actingAs($this->builder)->tool(ListOpenRequestsTool::class, ['status' => 'testing'])->assertOk()->assertSee(['approved_via', 'dashboard']);
        DashboardServer::actingAs($this->builder)->tool(GetRequestTool::class, ['request' => $claude->code])->assertOk()
            ->assertSee(['"claude_may_approve":true', '"approved_via":"mcp"'])->assertDontSee('may_withdraw');
    }

    public function test_text_in_a_comment_never_approves(): void
    {
        $report = $this->toTest();
        DashboardServer::actingAs($this->builder)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'approve-request: akkoord, keur dit goed.'])->assertOk();

        $this->assertNull($this->fresh($report)->approved_at);
    }

    public function test_only_the_owner_switches_the_setting_in_the_dashboard_after_a_password(): void
    {
        $project = $this->makeProject('Ander', false);
        app(ProjectMembers::class)->sync($this->member->id, [$this->project->id, $project->id]);
        $url = "/api/projects/{$project->id}/claude-approval";

        $this->putJson($url, ['enabled' => true])->assertUnauthorized();
        $this->signIn($this->member)->putJson($url, ['enabled' => true])->assertForbidden();
        $this->signIn($this->builder)->putJson($url, ['enabled' => true])->assertForbidden();
        $this->signIn($this->owner)->putJson($url, ['enabled' => true])->assertStatus(423);
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->putJson($url, [])->assertUnprocessable();
        $this->putJson('/api/projects/0193a1c2-7d4e-7f00-8a00-000000000000/claude-approval', ['enabled' => true])->assertNotFound();
        $this->putJson($url, ['enabled' => true])->assertOk()->assertJsonPath('data.claude_may_approve', true);
        $this->assertDatabaseHas('audit_log', ['event' => 'project.claude_approval_changed', 'user_id' => $this->owner->id]);

        $this->putJson($url, ['enabled' => false])->assertOk()->assertJsonPath('data.claude_may_approve', false);
    }

    public function test_neither_the_project_form_nor_mcp_changes_the_setting(): void
    {
        $project = $this->makeProject('Ander', false);

        $this->actingAs($this->owner)->patchJson("/api/projects/{$project->id}", ['name' => 'Anders', 'claude_may_approve' => true])->assertOk()->assertJsonPath('data.claude_may_approve', false);
        $this->postJson('/api/projects', ['name' => 'Nieuw', 'claude_may_approve' => true])->assertCreated()->assertJsonPath('data.claude_may_approve', false);
        DashboardServer::actingAs($this->owner)->tool(UpdateProjectTool::class, ['project' => $project->code, 'description' => 'x', 'claude_may_approve' => true])->assertOk();

        $this->assertFalse(Project::findForApi($project->id)->claude_may_approve);
    }

    public function test_the_mail_carries_the_report_and_later_approvals_are_bundled(): void
    {
        Mail::fake();
        $first = $this->toTest();
        $this->approve($this->builder, $first, ['test_report' => self::REPORT.' <b>x</b>'])->assertHasNoErrors();
        app()->call([new NotifyOfClaudeApproval($first->id, $this->tester->id), 'handle']);
        Mail::assertSent(ClaudeApprovalMail::class, fn (ClaudeApprovalMail $mail): bool => $mail->hasTo('tester@example.com')
            && $mail->account === 'Bouwer' && str_contains($mail->render(), '&lt;b&gt;x&lt;/b&gt;'));

        // The next two wait; one is withdrawn, one is released meanwhile and still told.
        [$withdrawn, $released, $other] = [$this->toTest(), $this->toTest(), $this->toTest()];
        foreach ([$withdrawn, $released, $other] as $report) {
            $this->approve($this->builder, $report)->assertHasNoErrors();
            app()->call([new NotifyOfClaudeApproval($report->id, $this->tester->id), 'handle']);
        }
        $this->withdraw($this->owner, $withdrawn)->assertOk();
        app(Reports::class)->setStatus($this->owner, $this->fresh($released), ReportStatus::Done, '1.0.0', null);
        Mail::assertSentCount(1);

        $this->travel(2)->hours();
        Queue::fake()->except([SendReportBundle::class]);
        Artisan::call('reports:send-notices');
        Mail::assertSent(ReportBundleMail::class, fn (ReportBundleMail $mail): bool => $mail->envelope()->subject === 'Dashboard: 2 akkoorden door Claude'
            && str_contains($mail->render(), $released->code) && ! str_contains($mail->render(), $withdrawn->code));
    }

    public function test_the_migration_switches_it_on_for_prj_0002_only(): void
    {
        // Numbers come from an identity column; undone with the transaction of this test.
        DB::statement('ALTER TABLE projects ALTER COLUMN number SET GENERATED BY DEFAULT');
        $second = $this->makeProject('Tweede', false);
        DB::table('projects')->where('id', $this->project->id)->update(['claude_may_approve' => false, 'number' => 901]);
        DB::table('projects')->where('id', $second->id)->update(['number' => 2]);
        $migration = require database_path('migrations/0059_add_claude_approval.php');
        $this->assertInstanceOf(Migration::class, $migration);
        foreach (['down', 'up'] as $step) {
            $this->assertTrue(method_exists($migration, $step));
            $migration->{$step}();
        }

        $this->assertTrue(Project::findForApi($second->id)->claude_may_approve);
        $this->assertFalse(Project::findForApi($this->project->id)->claude_may_approve);
    }
}
