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
