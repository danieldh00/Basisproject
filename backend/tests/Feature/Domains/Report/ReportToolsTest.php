<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\ListProjectsTool;
use App\Domains\Mcp\Tools\Reports\AddAttachmentTool;
use App\Domains\Mcp\Tools\Reports\CommentRequestTool;
use App\Domains\Mcp\Tools\Reports\CreateRequestTool;
use App\Domains\Mcp\Tools\Reports\GetRequestTool;
use App\Domains\Mcp\Tools\Reports\LinkPrTool;
use App\Domains\Mcp\Tools\Reports\ListOpenRequestsTool;
use App\Domains\Mcp\Tools\Reports\SetRequestStatusTool;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Report\Report;
use App\Domains\Report\ReportAttachment;
use App\Domains\Report\ReportComment;
use App\Domains\Report\ReportException;
use App\Domains\Report\ReportImage;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Reports over MCP (ADR 0028): a member files and answers, a builder picks up, links a PR and closes, the owner
 * reopens. Every user only sees the reports of their own projects.
 */
final class ReportToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $builder;

    private Project $shared;

    private Project $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->member = User::factory()->member()->withTwoFactor()->create(['email' => 'compagnon@example.com']);
        $this->builder = User::factory()->builder()->withTwoFactor()->create(['email' => 'bouwer@example.com']);
        $this->shared = Project::findForApi(Project::query()->create(['name' => 'Gedeeld', 'status' => 'active'])->id);
        $this->other = Project::findForApi(Project::query()->create(['name' => 'Privé', 'status' => 'active'])->id);
        app(ProjectMembers::class)->sync($this->member->id, [$this->shared->id]);
        app(ProjectMembers::class)->sync($this->builder->id, [$this->shared->id]);
    }

    /** A small PNG, as base64; with $secret appended after the image data (as a hidden payload would be). */
    private function png(string $secret = ''): string
    {
        $image = imagecreatetruecolor(800, 400);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 140, 200));
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean().$secret);
    }

    /** Files a report as the member and returns it. */
    private function report(string $title = 'Knop werkt niet'): Report
    {
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => $this->shared->code, 'type' => 'bug', 'title' => $title,
            'description' => 'Na opslaan gebeurt er niets.', 'priority' => 'hoog', 'device' => 'telefoon',
        ]))->assertOk()->assertHasNoErrors();

        return Report::query()->select(Report::COLUMNS)->where('title', $title)->firstOrFail();
    }

    public function test_tools_per_role(): void
    {
        DashboardServer::actingAs($this->member)->tool(SetRequestStatusTool::class, [])->assertNotRegistered();
        DashboardServer::actingAs($this->member)->tool(ListProjectsTool::class, [])->assertNotRegistered();
        DashboardServer::actingAs($this->builder)->tool(CreateRequestTool::class, [])->assertNotRegistered();
        DashboardServer::actingAs($this->builder)->tool(ListProjectsTool::class, [])->assertNotRegistered();
        DashboardServer::actingAs($this->owner)->tools()->assertRegistered([
            ListOpenRequestsTool::class, GetRequestTool::class, CreateRequestTool::class, CommentRequestTool::class,
            SetRequestStatusTool::class, LinkPrTool::class, AddAttachmentTool::class,
        ]);
    }

    public function test_member_files_a_report_that_starts_accepted_with_a_clean_screenshot(): void
    {
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => $this->shared->code, 'type' => 'wens', 'title' => 'Donkere modus',
            'description' => 'Graag een donkere modus.', 'screenshots' => [$this->png('VERBORGEN-LADING')],
        ]))->assertOk()->assertSee('accepted');

        $report = Report::query()->select(Report::COLUMNS)->firstOrFail();
        $this->assertMatchesRegularExpression('/^TAK-\d{4,}$/', $report->code);
        $this->assertSame(ReportStatus::Accepted, $report->status);
        $this->assertSame('wish', $report->type);
        $this->assertSame($this->member->id, $report->reporter_id);
        $stored = ReportAttachment::query()->value('content');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('VERBORGEN-LADING', (string) base64_decode($stored, true));
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.report_created', 'user_id' => $this->member->id]);
    }

    public function test_member_cannot_file_for_an_unshared_project_and_only_sees_shared_reports(): void
    {
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => $this->other->code, 'type' => 'bug', 'title' => 'x', 'description' => 'y',
        ]))->assertHasErrors(['niet met je gedeeld']);

        DashboardServer::actingAs($this->owner)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => $this->other->code, 'type' => 'bug', 'title' => 'Geheime melding', 'description' => 'y',
        ]))->assertHasNoErrors();
        $this->report('Zichtbare melding');

        DashboardServer::actingAs($this->member)->tool(ListOpenRequestsTool::class, [])
            ->assertSee('Zichtbare melding')->assertDontSee('Geheime melding');
        $secret = Report::query()->select(Report::COLUMNS)->where('title', 'Geheime melding')->firstOrFail();
        DashboardServer::actingAs($this->builder)->tool(GetRequestTool::class, ['request' => $secret->code])->assertHasErrors(['niet gevonden']);
        DashboardServer::actingAs($this->builder)->tool(CommentRequestTool::class, ['request' => $secret->code, 'comment' => 'x'])->assertHasErrors(['niet gevonden']);
        DashboardServer::actingAs($this->owner)->tool(ListOpenRequestsTool::class, [])->assertSee(['Zichtbare melding', 'Geheime melding']);
    }

    public function test_html_or_garbage_instead_of_an_image_is_refused(): void
    {
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => $this->shared->code, 'type' => 'bug', 'title' => 'x', 'description' => 'y',
            'screenshots' => [base64_encode('<html><script>alert(1)</script></html>')],
        ]))->assertHasErrors(['Alleen png, jpg of webp']);
        $this->assertSame(0, Report::query()->count());
    }

    public function test_building_is_atomic_and_only_from_accepted(): void
    {
        $report = $this->report();

        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'in bouw'])
            ->assertHasNoErrors()->assertSee('building');
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'in_bouw'])
            ->assertHasErrors(['Al opgepakt']);
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord'])
            ->assertHasErrors(['reden mee']);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.report_status_changed', 'user_id' => $this->builder->id]);
    }

    public function test_pr_link_then_done_needs_a_version_and_only_the_owner_reopens(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'PR open'])
            ->assertHasErrors(['link-pr']);
        DashboardServer::actingAs($this->builder)->tool(LinkPrTool::class, ['request' => $report->code, 'pr' => 'https://example.com/pull/1'])
            ->assertHasErrors(['PR-nummer']);
        DashboardServer::actingAs($this->builder)->tool(LinkPrTool::class, ['request' => $report->code, 'pr' => 'https://github.com/eigenaar/repo/pull/42'])
            ->assertHasNoErrors()->assertSee('pr_open');
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'pr_number' => 42, 'status' => 'pr_open']);

        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'klaar'])
            ->assertHasErrors(['versienummer']);
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'klaar', 'version' => '1.52.3'])
            ->assertHasNoErrors();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'afgewezen', 'reason' => 'x'])
            ->assertHasErrors(['afgesloten']);
        DashboardServer::actingAs($this->builder)->tool(ListOpenRequestsTool::class, [])->assertDontSee('Knop werkt niet');

        DashboardServer::actingAs($this->owner)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord'])
            ->assertHasNoErrors();
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'accepted', 'version' => null]);
    }

    public function test_a_builder_hands_back_a_report_with_a_reason(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(LinkPrTool::class, ['request' => $report->code, 'pr' => '42'])->assertHasNoErrors();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord', 'reason' => ' '])
            ->assertHasErrors(['reden mee']);
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord', 'reason' => 'PR gesloten zonder merge'])
            ->assertHasNoErrors()->assertSee('accepted');
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'accepted', 'pr_number' => null, 'pr_url' => null]);
        $this->assertDatabaseHas('report_comments', ['report_id' => $report->id, 'kind' => 'status', 'body' => 'Status: PR open → akkoord (PR gesloten zonder merge).']);

        // From an open question only the reporter's answer (or the owner) ends it, also with a reason.
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'vraag open'])->assertHasNoErrors();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord', 'reason' => 'Toch niet'])
            ->assertHasErrors(['vanzelf']);
    }

    public function test_a_report_in_building_goes_back_with_a_reason_and_the_owner_needs_none(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'in bouw'])->assertHasNoErrors();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord'])
            ->assertHasErrors(['reden mee']);
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord', 'reason' => 'Sessie gestopt'])
            ->assertHasNoErrors();
        $this->assertDatabaseHas('report_comments', ['report_id' => $report->id, 'kind' => 'status', 'body' => 'Status: in bouw → akkoord (Sessie gestopt).']);

        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'in bouw'])->assertHasNoErrors();
        app(Reports::class)->setStatus($this->owner, $report->refresh(), ReportStatus::Accepted, null, null);
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'accepted']);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'afgewezen'])
            ->assertHasErrors(['reden']);
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'afgewezen', 'reason' => 'Dubbel met TAK-0002'])
            ->assertHasNoErrors();
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'rejected', 'rejection_reason' => 'Dubbel met TAK-0002']);
    }

    public function test_an_answer_of_the_reporter_ends_the_question(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'vraag open'])->assertHasNoErrors();
        DashboardServer::actingAs($this->builder)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Welke browser?'])
            ->assertSee('question');
        DashboardServer::actingAs($this->member)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Safari op iPhone.'])
            ->assertSee('accepted');

        DashboardServer::actingAs($this->builder)->tool(GetRequestTool::class, ['request' => $report->code])
            ->assertSee(['Welke browser?', 'Safari op iPhone.', 'vraag open → akkoord']);
    }

    public function test_options_get_letters_and_put_the_report_on_question(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, [
            'request' => $report->code, 'title' => 'Knop rechts', 'image' => $this->png(), 'artifact_url' => 'https://evil.example/x',
        ])->assertHasErrors(['claude.ai']);
        DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, [
            'request' => $report->code, 'title' => 'Knop rechts', 'image' => $this->png(), 'artifact_url' => 'https://claude.ai/artifact/abc123',
        ])->assertHasNoErrors()->assertSee('"option":"A"');
        DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, [
            'request' => $report->code, 'title' => 'Knop onder', 'image' => $this->png(),
        ])->assertHasNoErrors()->assertSee('"option":"B"');

        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'question']);
        DashboardServer::actingAs($this->member)->tool(GetRequestTool::class, ['request' => $report->code])
            ->assertSee(['Option A:', 'Option B:', 'Knop onder']);
    }

    public function test_one_attachment_cannot_hold_several_options(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, [
            'request' => $report->code, 'title' => 'Optie A, B en C: productkaart', 'image' => $this->png(),
        ])->assertHasErrors(['één aanroep per optie']);
    }

    public function test_since_only_returns_reports_changed_afterwards(): void
    {
        $this->report('Oud');
        $this->travel(2)->hours();
        $cutoff = now()->subHour()->toIso8601String();
        $this->report('Nieuw');

        DashboardServer::actingAs($this->builder)->tool(ListOpenRequestsTool::class, ['since' => $cutoff])
            ->assertSee('Nieuw')->assertDontSee('"Oud"');
        $withOffset = now()->subMinutes(30)->setTimezone('+01:00')->toIso8601String();
        DashboardServer::actingAs($this->builder)->tool(ListOpenRequestsTool::class, ['since' => $withOffset])
            ->assertSee('Nieuw')->assertDontSee('"Oud"');
        DashboardServer::actingAs($this->builder)->tool(ListOpenRequestsTool::class, ['status' => 'onbekend'])->assertHasErrors(['Onbekende status']);
    }

    public function test_builder_cannot_touch_reports_of_an_unshared_project(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => $this->other->code, 'type' => 'bug', 'title' => 'Andermans melding', 'description' => 'y',
        ]))->assertHasNoErrors();
        $code = Report::query()->select(Report::COLUMNS)->firstOrFail()->code;

        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $code, 'status' => 'in bouw'])->assertHasErrors(['niet gevonden']);
        DashboardServer::actingAs($this->builder)->tool(LinkPrTool::class, ['request' => $code, 'pr' => '12'])->assertHasErrors(['niet gevonden']);
        DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, ['request' => $code, 'title' => 'x', 'image' => $this->png()])->assertHasErrors(['niet gevonden']);
        DashboardServer::actingAs($this->builder)->tool(ListOpenRequestsTool::class, [])->assertDontSee('Andermans melding');
        $this->assertDatabaseHas('project_tasks', ['title' => 'Andermans melding', 'status' => 'accepted', 'pr_number' => null]);
    }

    public function test_the_service_refuses_a_report_from_a_builder(): void
    {
        $this->expectException(ReportException::class);
        $this->expectExceptionMessage('builder_cannot_report');

        app(Reports::class)->create($this->builder, $this->shared->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => 'x', 'body' => 'y', 'page' => null, 'device' => null,
        ], []);
    }

    public function test_image_limits(): void
    {
        $this->assertSame('image_too_large', ReportImage::fromBase64(base64_encode(str_repeat('a', ReportImage::MAX_BYTES + 1))));
        // Only the header is read before decoding: a PNG that claims 5000 x 5000 pixels is refused without decoding it.
        $this->assertSame('image_dimensions', ReportImage::fromBase64(base64_encode($this->pngHeader(5000, 5000))));
        $this->assertSame('image_dimensions', ReportImage::fromBase64(base64_encode($this->pngHeader(9000, 10))));
        $this->assertSame('image_invalid', ReportImage::fromBase64('geen base64!'));
        $this->assertIsArray(ReportImage::fromBase64($this->png()));
    }

    public function test_cropped_or_non_colour_screenshots_are_refused(): void
    {
        $small = imagecreatetruecolor(265, 85);
        ob_start();
        imagepng($small);
        $this->assertSame('image_too_small', ReportImage::fromBase64(base64_encode((string) ob_get_clean()), true));

        $palette = imagecreate(800, 400);
        imagecolorallocate($palette, 255, 255, 255);
        ob_start();
        imagepng($palette);
        $this->assertSame('image_colour', ReportImage::fromBase64(base64_encode((string) ob_get_clean()), true));

        $grey = imagecreatetruecolor(800, 400);
        ob_start();
        imagejpeg($grey);
        $this->assertIsArray(ReportImage::fromBase64(base64_encode((string) ob_get_clean()), true));
    }

    /** A PNG signature plus an IHDR chunk for the given size, without pixel data. */
    private function pngHeader(int $width, int $height): string
    {
        $data = 'IHDR'.pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n".pack('N', 13).$data.pack('N', crc32($data));
    }

    public function test_only_the_reporter_ends_a_question_the_owner_asked(): void
    {
        $report = $this->report();
        $colleague = User::factory()->member()->withTwoFactor()->create(['email' => 'collega@example.com']);
        app(ProjectMembers::class)->sync($colleague->id, [$this->shared->id]);
        DashboardServer::actingAs($this->owner)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'vraag open'])->assertHasNoErrors();

        DashboardServer::actingAs($colleague)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Ik heb dit ook.'])
            ->assertSee('question');
        DashboardServer::actingAs($this->owner)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Welke knop precies?'])
            ->assertSee('question');
        DashboardServer::actingAs($this->member)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Antwoord.'])
            ->assertSee('accepted');
    }

    public function test_the_owner_answers_a_question_a_builder_asked(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Eerst indelen of meteen verplicht?'])->assertHasNoErrors();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'vraag open'])->assertHasNoErrors();
        DashboardServer::actingAs($this->builder)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Nog een detail.'])
            ->assertSee('question');

        DashboardServer::actingAs($this->owner)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Ga voor optie 1.'])
            ->assertSee('accepted');
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('report_comments', ['report_id' => $report->id, 'user_id' => $this->owner->id, 'kind' => 'status', 'body' => 'Status: vraag open → akkoord.']);
    }

    public function test_only_the_owner_ends_a_question_by_hand(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'vraag open'])->assertHasNoErrors();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord'])->assertHasErrors();
        DashboardServer::actingAs($this->owner)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord'])->assertHasNoErrors();
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'accepted']);

        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'in bouw'])->assertHasNoErrors();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord'])->assertHasErrors();
        DashboardServer::actingAs($this->owner)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'akkoord'])->assertHasNoErrors();
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'accepted']);
    }

    public function test_an_unshared_project_code_looks_like_an_unknown_one(): void
    {
        DashboardServer::actingAs($this->member)->tool(ListOpenRequestsTool::class, ['project' => $this->other->code])->assertHasErrors(['niet met je gedeeld']);
        DashboardServer::actingAs($this->member)->tool(ListOpenRequestsTool::class, ['project' => 'PRJ-9999'])->assertHasErrors(['niet met je gedeeld']);
    }

    public function test_a_member_names_the_project_and_gets_its_projects_when_not_found(): void
    {
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => '  gedeeld ', 'type' => 'wens', 'title' => 'Op naam gemeld', 'description' => 'y',
        ]))->assertOk()->assertHasNoErrors();
        $this->assertDatabaseHas('project_tasks', ['title' => 'Op naam gemeld', 'project_id' => $this->shared->id]);
        DashboardServer::actingAs($this->member)->tool(ListOpenRequestsTool::class, ['project' => 'Gedeeld'])->assertSee('Op naam gemeld');

        // The name of an unshared project is unknown to the member, and the answer lists only the shared projects.
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => 'Privé', 'type' => 'bug', 'title' => 'x', 'description' => 'y',
        ]))->assertHasErrors(['niet met je gedeeld', $this->shared->code.' Gedeeld'])->assertDontSee($this->other->code);
    }

    public function test_caps_on_options_comments_and_open_reports(): void
    {
        $report = $this->report();
        for ($i = 0; $i < ReportAttachment::MAX_OPTIONS; $i++) {
            DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, ['request' => $report->code, 'title' => 'Optie', 'image' => $this->png()])->assertHasNoErrors();
        }
        DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, ['request' => $report->code, 'title' => 'Te veel', 'image' => $this->png()])
            ->assertHasErrors(['hoogstens 8 opties']);
        $this->assertDatabaseHas('report_attachments', ['report_id' => $report->id, 'label' => 'H']);
        $this->assertDatabaseMissing('report_attachments', ['report_id' => $report->id, 'label' => 'I']);

        DB::table('report_comments')->insert(array_map(fn (int $i): array => [
            'id' => (string) Str::uuid7(), 'report_id' => $report->id, 'user_id' => $this->member->id, 'kind' => 'comment',
            'body' => 'r'.$i, 'created_at' => now(),
        ], range(1, 300)));
        DashboardServer::actingAs($this->member)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Nog één'])
            ->assertHasErrors(['maximum van 300']);

        DB::table('project_tasks')->insert(array_map(fn (int $i): array => [
            'id' => (string) Str::uuid7(), 'project_id' => $this->shared->id, 'reporter_id' => $this->member->id, 'type' => 'bug',
            'priority' => 'normal', 'title' => 't'.$i, 'description' => 'b', 'status' => 'accepted', 'created_at' => now(), 'updated_at' => now(),
        ], range(1, 499)));
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => $this->shared->code, 'type' => 'bug', 'title' => 'Eén te veel', 'description' => 'y',
        ]))->assertHasErrors(['500 open meldingen']);
    }

    public function test_full_report_returns_every_screenshot_and_option(): void
    {
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => $this->shared->code, 'type' => 'bug', 'title' => 'Vol', 'description' => 'x',
            'screenshots' => array_fill(0, ReportAttachment::MAX_SCREENSHOTS, $this->png()),
        ]))->assertHasNoErrors();
        $report = Report::query()->select(Report::COLUMNS)->where('title', 'Vol')->firstOrFail();
        for ($i = 0; $i < ReportAttachment::MAX_OPTIONS; $i++) {
            DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, ['request' => $report->code, 'title' => 'Optie', 'image' => $this->png()])->assertHasNoErrors();
        }

        DashboardServer::actingAs($this->member)->tool(GetRequestTool::class, ['request' => $report->code])
            ->assertHasNoErrors()->assertSee('Option A:')->assertSee('Option H:')->assertSee('Screenshot:');
    }

    public function test_get_request_keeps_options_and_skips_screenshots_over_the_byte_budget(): void
    {
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => $this->shared->code, 'type' => 'bug', 'title' => 'Zwaar', 'description' => 'x',
            'screenshots' => [$this->png(), $this->png()],
        ]))->assertHasNoErrors();
        $report = Report::query()->select(Report::COLUMNS)->where('title', 'Zwaar')->firstOrFail();
        DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, ['request' => $report->code, 'title' => 'Optie', 'image' => $this->png()])->assertHasNoErrors();
        // Pretend the screenshots are large: 2 x 12 MB does not fit the 20 MB answer, the option always does.
        DB::table('report_attachments')->where('report_id', $report->id)->where('kind', 'screenshot')->update(['size' => 12 * 1024 * 1024]);

        DashboardServer::actingAs($this->member)->tool(GetRequestTool::class, ['request' => $report->code])
            ->assertHasNoErrors()->assertSee('Option A:')->assertSee('Screenshot:')->assertSee('1 image(s) not sent');
    }

    public function test_same_pr_twice_writes_nothing_and_all_lines_are_capped(): void
    {
        $report = $this->report();
        $pr = ['request' => $report->code, 'pr' => 'https://github.com/eigenaar/repo/pull/42'];
        DashboardServer::actingAs($this->builder)->tool(LinkPrTool::class, $pr)->assertHasNoErrors();
        $lines = DB::table('report_comments')->where('report_id', $report->id)->count();
        DashboardServer::actingAs($this->builder)->tool(LinkPrTool::class, $pr)->assertHasNoErrors();
        $this->assertSame($lines, DB::table('report_comments')->where('report_id', $report->id)->count());

        DB::table('report_comments')->insert(array_map(fn (int $i): array => [
            'id' => (string) Str::uuid7(), 'report_id' => $report->id, 'user_id' => $this->builder->id, 'kind' => 'status',
            'body' => 's'.$i, 'created_at' => now(),
        ], range(1, ReportComment::MAX_LINES_PER_REPORT - $lines)));
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'vraag open'])
            ->assertHasErrors(['maximum van 600 regels']);
        $this->assertSame(ReportStatus::PrOpen, Report::query()->select(Report::COLUMNS)->findOrFail($report->id)->status);
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'afgewezen', 'reason' => 'Dubbel'])
            ->assertHasNoErrors();
    }

    public function test_archived_project_takes_no_reports_and_long_lists_say_so(): void
    {
        DB::table('project_tasks')->insert(array_map(fn (int $i): array => [
            'id' => (string) Str::uuid7(), 'project_id' => $this->shared->id, 'reporter_id' => $this->member->id, 'type' => 'bug',
            'priority' => 'normal', 'title' => 't'.$i, 'description' => 'b', 'status' => 'accepted', 'created_at' => now(), 'updated_at' => now(),
        ], range(1, 101)));
        DashboardServer::actingAs($this->builder)->tool(ListOpenRequestsTool::class, [])->assertSee('"truncated":true');

        DB::table('projects')->where('id', $this->shared->id)->update(['archived_at' => now()]);
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => $this->shared->code, 'type' => 'bug', 'title' => 'Te laat', 'description' => 'y',
        ]))->assertHasErrors(['niet met je gedeeld']);
    }

    public function test_no_pr_while_a_question_is_open_and_artifact_links_are_checked(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, [
            'request' => $report->code, 'title' => 'Optie', 'image' => $this->png(), 'artifact_url' => 'https://evil.example/artifact/x',
        ])->assertHasErrors(['claude.ai of claude.com']);
        DashboardServer::actingAs($this->builder)->tool(AddAttachmentTool::class, [
            'request' => $report->code, 'title' => 'Optie', 'image' => $this->png(), 'artifact_url' => 'https://claude.ai/artifact/abc123',
        ])->assertHasNoErrors();

        // Linking from "vraag open" is allowed (ADR 0048); setting PR open or closing by hand is not.
        DB::table('project_tasks')->where('id', $report->id)->update(['pr_number' => 5]);
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'PR open'])
            ->assertHasErrors(['vraag open voor de melder']);
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'question']);
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'klaar', 'version' => '1.0.0'])
            ->assertHasErrors(['vraag open voor de melder']);
    }

    public function test_building_from_open_question_is_allowed_and_a_double_claim_is_refused(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'vraag open'])->assertHasNoErrors();

        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'in bouw'])
            ->assertHasNoErrors()->assertSee('building');
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'building']);
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'in bouw'])
            ->assertHasErrors(['Al opgepakt']);
        $this->assertDatabaseHas('report_comments', ['report_id' => $report->id, 'user_id' => $this->builder->id, 'body' => 'Status: vraag open → in bouw.']);
        $this->assertSame(1, DB::table('report_comments')->where('report_id', $report->id)->where('body', 'like', '%→ in bouw%')->count());
    }

    public function test_pr_link_from_open_question_sets_pr_open(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'vraag open'])->assertHasNoErrors();

        DashboardServer::actingAs($this->builder)->tool(LinkPrTool::class, ['request' => $report->code, 'pr' => '#5'])
            ->assertHasNoErrors()->assertSee('pr_open');
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'pr_open', 'pr_number' => 5]);
        $this->assertDatabaseHas('report_comments', ['report_id' => $report->id, 'user_id' => $this->builder->id, 'body' => 'Status: vraag open → PR open.']);
    }

    public function test_every_tool_decides_its_own_roles(): void
    {
        // A new tool without shouldRegister() would be visible to every member and builder.
        $tools = (new \ReflectionClass(DashboardServer::class))->getProperty('tools')->getDefaultValue();
        $this->assertIsArray($tools);
        $this->assertNotEmpty($tools);
        foreach ($tools as $tool) {
            $this->assertIsString($tool);
            $this->assertTrue(class_exists($tool));
            $this->assertSame($tool, (new \ReflectionMethod($tool, 'shouldRegister'))->getDeclaringClass()->getName(), $tool.' mist shouldRegister()');
        }
    }

    public function test_a_closed_report_still_takes_comments(): void
    {
        $report = $this->report();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'afgewezen', 'reason' => 'Werkt zoals bedoeld'])
            ->assertHasNoErrors();
        DashboardServer::actingAs($this->member)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Toch niet, zie stap 3.'])
            ->assertHasNoErrors();
        $this->assertDatabaseHas('project_tasks', ['id' => $report->id, 'status' => 'rejected']);
    }

    public function test_pr_references(): void
    {
        $this->assertSame(['number' => 12, 'url' => null], LinkPrTool::parsePr('#12'));
        $this->assertSame(['number' => 7, 'url' => 'https://github.com/a/b/pull/7'], LinkPrTool::parsePr('https://github.com/a/b/pull/7/'));
        $this->assertNull(LinkPrTool::parsePr('#0'));
        $this->assertNull(LinkPrTool::parsePr('https://gitlab.com/a/b/pull/7'));
        $this->assertNull(LinkPrTool::parsePr('javascript:alert(1)'));
    }
}
