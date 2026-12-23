<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Mcp\BuilderTokens\BuilderAccessToken;
use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Reports\CommentRequestTool;
use App\Domains\Mcp\Tools\Reports\GetRequestTool;
use App\Domains\Mcp\Tools\Reports\ListOpenRequestsTool;
use App\Domains\Mcp\Tools\Reports\SetRequestStatusTool;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Report\NotifyReporterOfTesting;
use App\Domains\Report\Report;
use App\Domains\Report\ReportException;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Domains\Report\TestRequestMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * "Te testen" (ADR 0074): the builder offers a change with instructions, only the signed-in reporter or the owner
 * approves or refuses it in the dashboard, and a new build drops the approval.
 */
final class ReportTestingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $builder;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->owner = User::factory()->withTwoFactor()->create(['name' => 'Daniël']);
        $this->member = User::factory()->member()->withTwoFactor()->create(['name' => 'Compagnon', 'email' => 'compagnon@example.com']);
        $this->builder = User::factory()->builder()->withTwoFactor()->create(['email' => 'bouwer@example.com']);
        $this->project = Project::findForApi(Project::query()->create(['name' => 'AquaTech', 'status' => 'active'])->id);
        app(ProjectMembers::class)->sync($this->member->id, [$this->project->id]);
        app(ProjectMembers::class)->sync($this->builder->id, [$this->project->id]);
    }

    private function file(): Report
    {
        return app(Reports::class)->create($this->member, $this->project->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => 'Knop werkt niet', 'body' => 'Na opslaan gebeurt er niets.', 'page' => null, 'device' => null,
        ], []);
    }

    private function toTest(?Report $report = null): Report
    {
        $reports = app(Reports::class);
        $report ??= $reports->setStatus($this->builder, $this->file(), ReportStatus::Building, null, null);

        return $reports->setStatus($this->builder, $report, ReportStatus::Testing, null, null, ['instructions' => 'Sla op en kijk.', 'url' => 'https://test.example.com/x']);
    }

    private function fresh(Report $report): Report
    {
        return Report::query()->select(Report::COLUMNS)->findOrFail($report->id);
    }

    /**
     * @return TestResponse<Response>
     */
    private function verdict(User $user, Report $report, string $verdict = 'approve', ?string $reason = null, int $round = 1): TestResponse
    {
        return $this->actingAs($user)->postJson('/api/reports/'.$report->id.'/verdict', ['verdict' => $verdict, 'round' => $round, 'reason' => $reason]);
    }

    public function test_a_builder_sets_testing_with_instructions_through_mcp(): void
    {
        $report = app(Reports::class)->setStatus($this->builder, $this->file(), ReportStatus::Building, null, null);

        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'testing'])
            ->assertHasErrors(['test_instructions']);
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, [
            'request' => $report->code, 'status' => 'testing', 'test_instructions' => 'Sla op en kijk.', 'test_url' => 'https://test.example.com/x',
        ])->assertOk();

        $this->assertSame(ReportStatus::Testing, $this->fresh($report)->status);
        Queue::assertPushed(NotifyReporterOfTesting::class, fn (NotifyReporterOfTesting $job): bool => $job->recipientId === $this->member->id);
        DashboardServer::actingAs($this->builder)->tool(GetRequestTool::class, ['request' => $report->code])
            ->assertSee(['te testen', 'Sla op en kijk.', 'waiting']);
    }

    public function test_the_reporter_approves_and_mcp_shows_who_and_when(): void
    {
        $report = $this->toTest();
        $this->actingAs($this->member)->getJson('/api/reports/waiting')->assertExactJson(['data' => ['count' => 1]]);

        $this->verdict($this->member, $report)->assertOk()
            ->assertJsonPath('data.status', 'te testen')
            ->assertJsonPath('data.approval.state', 'approved')
            ->assertJsonPath('data.approval.approved_by', 'Compagnon');

        $stored = $this->fresh($report);
        $this->assertSame($this->member->id, $stored->approved_by);
        $this->assertNotNull($stored->approved_at);
        $this->actingAs($this->member)->getJson('/api/reports/waiting')->assertExactJson(['data' => ['count' => 0]]);
        DashboardServer::actingAs($this->builder)->tool(ListOpenRequestsTool::class, ['status' => 'testing'])
            ->assertSee(['approved', 'Compagnon', $stored->approved_at->toIso8601String()]);
    }

    public function test_the_owner_approves_too(): void
    {
        $report = $this->toTest();

        $this->verdict($this->owner, $report)->assertOk()->assertJsonPath('data.approval.approved_by', 'Daniël');
    }

    public function test_a_builder_cannot_record_an_approval(): void
    {
        $report = $this->toTest();

        // Signed in to the dashboard: the route is not one a builder has.
        $this->verdict($this->builder, $report)->assertForbidden();
        // Through MCP there is no status and no tool that approves; a comment is no approval.
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'approved'])->assertHasErrors();
        DashboardServer::actingAs($this->builder)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Akkoord'])->assertOk();
        $this->assertNull($this->fresh($report)->approved_at);
    }

    public function test_the_ai_connection_is_refused_even_as_owner(): void
    {
        $report = $this->toTest();
        $connector = $this->owner->withAccessToken(new BuilderAccessToken('00000000-0000-0000-0000-000000000000'));

        try {
            app(Reports::class)->approve($connector, $report, 1);
            $this->fail('A token must not approve.');
        } catch (ReportException $exception) {
            $this->assertSame('verdict_dashboard_only', $exception->key);
        }
        $this->assertNull($this->fresh($report)->approved_at);
    }

    public function test_another_member_cannot_approve(): void
    {
        $report = $this->toTest();
        $other = User::factory()->member()->withTwoFactor()->create(['email' => 'ander@example.com']);
        app(ProjectMembers::class)->sync($other->id, [$this->project->id]);

        $this->verdict($other, $report)->assertForbidden();
        $this->assertNull($this->fresh($report)->approved_at);
    }

    /** A member who filed nothing, marked as tester of the given project (ADR 0076). */
    private function tester(Project $project): User
    {
        $tester = User::factory()->member()->withTwoFactor()->create(['name' => 'Tester', 'email' => 'tester@example.com']);
        app(ProjectMembers::class)->sync($tester->id, [$this->project->id, $project->id]);
        app(ProjectMembers::class)->syncTester($tester->id, [$project->id]);

        return $tester;
    }

    private function filedByOwner(): Report
    {
        $reports = app(Reports::class);
        $report = $reports->create($this->owner, $this->project->id, [
            'type' => 'wish', 'priority' => 'normal', 'title' => 'Nieuwe kolom', 'body' => 'Graag een kolom erbij.', 'page' => null, 'device' => null,
        ], []);

        return $this->toTest($reports->setStatus($this->builder, $report, ReportStatus::Building, null, null));
    }

    /**
     * @return list<string>
     */
    private function notified(): array
    {
        $ids = [];
        Queue::assertPushed(NotifyReporterOfTesting::class, function (NotifyReporterOfTesting $job) use (&$ids): bool {
            $ids[] = $job->recipientId;

            return true;
        });
        sort($ids);

        return $ids;
    }

    public function test_the_owner_is_notified_of_their_own_request_when_the_project_has_no_tester(): void
    {
        $this->filedByOwner();

        $this->assertSame([$this->owner->id], $this->notified());
    }

    public function test_the_owner_is_notified_again_when_the_only_tester_is_blocked(): void
    {
        $tester = $this->tester($this->project);
        $tester->forceFill(['blocked_at' => now()])->save();
        $this->filedByOwner();

        $this->assertSame([$this->owner->id], $this->notified());
    }

    public function test_a_request_of_a_member_notifies_the_member_and_the_tester_but_not_the_owner(): void
    {
        $tester = $this->tester($this->project);
        $this->toTest();

        $expected = [$this->member->id, $tester->id];
        sort($expected);
        $this->assertSame($expected, $this->notified());
    }

    public function test_a_tester_approves_a_request_of_the_owner_under_their_own_name(): void
    {
        $tester = $this->tester($this->project);
        $report = $this->filedByOwner();

        $this->assertSame([$tester->id], $this->notified());
        $this->actingAs($tester)->getJson('/api/reports/waiting')->assertExactJson(['data' => ['count' => 1]]);
        $this->actingAs($tester)->getJson('/api/reports/'.$report->id)->assertOk()
            ->assertJsonPath('data.may_judge', true)
            ->assertJsonPath('data.waiting_on', 'you')
            ->assertJsonPath('data.test.instructions', 'Sla op en kijk.');

        $this->verdict($tester, $report)->assertOk()->assertJsonPath('data.approval.approved_by', 'Tester');

        $this->assertSame($tester->id, $this->fresh($report)->approved_by);
        $this->actingAs($tester)->getJson('/api/reports/waiting')->assertExactJson(['data' => ['count' => 0]]);
        DashboardServer::actingAs($this->builder)->tool(GetRequestTool::class, ['request' => $report->code])
            ->assertSee(['approved', 'Tester'])->assertDontSee('may_judge');
    }

    public function test_a_tester_refuses_a_request_of_the_owner(): void
    {
        $tester = $this->tester($this->project);
        $report = $this->filedByOwner();

        $this->verdict($tester, $report, 'reject', 'Kolom is leeg.')->assertOk()->assertJsonPath('data.status', 'akkoord');
    }

    public function test_a_member_who_is_tester_of_another_project_cannot_judge(): void
    {
        $elsewhere = $this->tester(Project::findForApi(Project::query()->create(['name' => 'Ander', 'status' => 'active'])->id));
        $report = $this->filedByOwner();

        $this->actingAs($elsewhere)->getJson('/api/reports/'.$report->id)->assertOk()
            ->assertJsonPath('data.may_judge', false)->assertJsonPath('data.waiting_on', 'reporter');
        $this->actingAs($elsewhere)->getJson('/api/reports/waiting')->assertExactJson(['data' => ['count' => 0]]);
        $this->verdict($elsewhere, $report)->assertForbidden()->assertJsonPath('code', 'verdict_not_allowed');
        $this->verdict($elsewhere, $report, 'reject', 'Nee.')->assertForbidden();
        $this->assertNull($this->fresh($report)->approved_at);
        Queue::assertNotPushed(NotifyReporterOfTesting::class, fn (NotifyReporterOfTesting $job): bool => $job->recipientId === $elsewhere->id);
    }

    public function test_a_tester_who_lost_the_project_cannot_judge_or_be_notified(): void
    {
        Mail::fake();
        $tester = $this->tester($this->project);
        $report = $this->filedByOwner();
        app(ProjectMembers::class)->sync($tester->id, []);

        $this->verdict($tester, $report)->assertNotFound();
        (new NotifyReporterOfTesting($report->id, 1, $tester->id))->handle(app(Reports::class));

        Mail::assertNothingSent();
    }

    public function test_the_tester_mark_never_works_through_a_token_or_for_a_builder(): void
    {
        $tester = $this->tester($this->project);
        $report = $this->filedByOwner();
        $connector = $tester->withAccessToken(new BuilderAccessToken('00000000-0000-0000-0000-000000000000'));
        // Even with the mark forced into the database a builder stays refused.
        app(ProjectMembers::class)->syncTester($this->builder->id, [$this->project->id]);

        foreach (['verdict_dashboard_only' => $connector, 'verdict_not_allowed' => $this->builder] as $key => $user) {
            try {
                app(Reports::class)->approve($user, $report, 1);
                $this->fail('Must not approve.');
            } catch (ReportException $exception) {
                $this->assertSame($key, $exception->key);
            }
        }
        $this->assertNull($this->fresh($report)->approved_at);
    }

    public function test_not_good_needs_a_reason_and_returns_the_request_with_high_priority(): void
    {
        $report = $this->toTest();

        $this->verdict($this->member, $report, 'reject')->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->verdict($this->member, $report, 'reject', 'Knop doet nog niets.')->assertOk()
            ->assertJsonPath('data.status', 'akkoord')->assertJsonPath('data.priority', 'hoog')->assertJsonPath('data.approval', null);

        $this->assertDatabaseHas('report_comments', ['report_id' => $report->id, 'kind' => 'comment', 'body' => 'Niet goed: Knop doet nog niets.']);
    }

    public function test_building_or_testing_again_clears_an_approval_and_an_old_screen_cannot_approve(): void
    {
        $report = $this->toTest();
        $this->verdict($this->member, $report)->assertOk();

        $again = $this->toTest($this->fresh($report));
        $this->assertNull($again->approved_at);
        $this->assertNull($again->approved_by);
        $this->verdict($this->member, $report, round: 1)->assertUnprocessable()->assertJsonPath('code', 'test_changed');

        $this->verdict($this->member, $report, round: 2)->assertOk();
        app(Reports::class)->setStatus($this->builder, $this->fresh($report), ReportStatus::Building, null, null);
        $this->assertNull($this->fresh($report)->approved_at);
    }

    public function test_done_after_the_release_keeps_the_approval(): void
    {
        $report = $this->toTest();
        $this->verdict($this->member, $report)->assertOk();

        app(Reports::class)->setStatus($this->builder, $this->fresh($report), ReportStatus::Done, '1.2.3', null);

        $this->assertSame($this->member->id, $this->fresh($report)->approved_by);
    }

    public function test_the_notification_mails_the_instructions_to_the_reporter(): void
    {
        Mail::fake();
        $report = $this->toTest();

        (new NotifyReporterOfTesting($report->id, 1, $this->member->id))->handle(app(Reports::class));

        Mail::assertSent(TestRequestMail::class, fn (TestRequestMail $mail): bool => $mail->hasTo('compagnon@example.com') && $mail->instructions === 'Sla op en kijk.');
    }
}
