<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Reports\AddRequestAttachmentTool;
use App\Domains\Mcp\Tools\Reports\CommentRequestTool;
use App\Domains\Mcp\Tools\Reports\CreateRequestTool;
use App\Domains\Mcp\Tools\Reports\GetRequestTool;
use App\Domains\Mcp\Tools\Reports\SetRequestStatusTool;
use App\Domains\Mcp\Tools\Reports\UpdateRequestTool;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Report\Report;
use App\Domains\Report\ReportAttachment;
use App\Domains\Report\ReportComment;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A complete report in one go (ADR 0040): create-request asks every question of the template and at least one
 * screenshot, the reporter adds screenshots and rewrites their own report later, and the builder gets it all back.
 */
final class ReportFillInTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private User $colleague;

    private User $builder;

    private Project $shared;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->withTwoFactor()->create(); // the owner: the first user
        $this->member = User::factory()->member()->withTwoFactor()->create(['email' => 'compagnon@example.com']);
        $this->colleague = User::factory()->member()->withTwoFactor()->create(['email' => 'collega@example.com']);
        $this->builder = User::factory()->builder()->withTwoFactor()->create(['email' => 'bouwer@example.com']);
        $this->shared = Project::findForApi(Project::query()->create(['name' => 'Gedeeld', 'status' => 'active'])->id);
        foreach ([$this->member, $this->colleague, $this->builder] as $user) {
            app(ProjectMembers::class)->sync($user->id, [$this->shared->id]);
        }
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(20, 10);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 140, 200));
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }

    /** A bug as the member, with one described screenshot. */
    private function bug(string $title = 'Opslaan geeft een fout'): Report
    {
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, [
            'project' => 'Gedeeld', 'type' => 'bug', 'title' => $title, 'priority' => 'hoog', 'device' => 'pc',
            'where' => 'Artikelen > Alle artikelen > + Artikel', 'url' => 'https://voorbeeld.test/app/artikelen/',
            'role' => 'medewerker', 'current' => '1. Artikel invullen 2. Opslaan: foutmelding',
            'desired' => 'Artikel wordt opgeslagen', 'acceptance' => 'Klaar als het artikel na opslaan in de lijst staat.',
            'out_of_scope' => 'De lijst zelf', 'priority_reason' => 'Blokkeert werk', 'related' => 'TAK-0001',
            'steps' => '1. + Artikel 2. Opslaan', 'error' => 'Melding "Er ging iets mis" in plaats van opslaan',
            'when' => '9-12-2026 10:00, altijd', 'must_have' => 'mag niet in een bug',
            'screenshots' => [['image' => $this->png(), 'description' => 'De foutmelding na opslaan']],
        ])->assertOk()->assertHasNoErrors();

        return Report::query()->select(Report::COLUMNS)->where('title', $title)->firstOrFail();
    }

    public function test_every_answer_lands_in_the_report_under_its_own_heading(): void
    {
        $report = $this->bug();

        $this->assertStringStartsWith("## Waar\nArtikelen > Alle artikelen > + Artikel\n\n## Adres (URL)", $report->body);
        foreach (['## Rol van de gebruiker', '## Klaar als', '## Hoort er niet bij', '## Hangt samen met'."\nTAK-0001", '## Stappen om het na te doen', '## Wanneer en hoe vaak'] as $section) {
            $this->assertStringContainsString($section, $report->body);
        }
        $this->assertStringNotContainsString('Moet hebben', $report->body, 'a question of a wish stays out of a bug');
        $this->assertSame('Artikelen > Alle artikelen > + Artikel', $report->page);
        $this->assertSame('De foutmelding na opslaan', ReportAttachment::query()->value('title'));

        DashboardServer::actingAs($this->builder)->tool(GetRequestTool::class, ['request' => $report->code])
            ->assertHasNoErrors()->assertSee('Schermafbeelding: De foutmelding na opslaan')->assertSee('## Klaar als');
    }

    public function test_a_missing_answer_creates_nothing_and_says_what_to_ask(): void
    {
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => 'Gedeeld', 'type' => 'wens', 'title' => 'Exporteren', 'acceptance' => ' ', 'fallback' => null,
        ]))->assertHasErrors(['Nog niets aangemaakt', 'Klaar als', 'Als het niet precies zo kan']);

        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => 'Gedeeld', 'type' => 'bug', 'title' => 'Fout', 'no_screenshot_reason' => null,
        ]))->assertHasErrors(['minstens één schermafbeelding', 'foutmelding']);

        $this->assertSame(0, Report::query()->count());
    }

    public function test_a_report_without_screenshot_says_why(): void
    {
        DashboardServer::actingAs($this->member)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => 'Gedeeld', 'type' => 'wens', 'title' => 'Exporteren', 'no_screenshot_reason' => 'Het scherm bestaat nog niet.',
        ]))->assertHasNoErrors();

        $body = Report::query()->value('body');
        $this->assertIsString($body);
        $this->assertStringEndsWith("## Geen schermafbeelding\nHet scherm bestaat nog niet.", $body);
    }

    public function test_the_reporter_adds_screenshots_to_their_own_open_report_only(): void
    {
        $report = $this->bug();
        DashboardServer::actingAs($this->builder)->tool(AddRequestAttachmentTool::class, [])->assertNotRegistered();

        DashboardServer::actingAs($this->colleague)->tool(AddRequestAttachmentTool::class, [
            'request' => $report->code, 'image' => $this->png(), 'description' => 'x',
        ])->assertHasErrors(['Alleen de melder']);

        for ($i = 2; $i <= ReportAttachment::MAX_SCREENSHOTS; $i++) {
            DashboardServer::actingAs($this->member)->tool(AddRequestAttachmentTool::class, [
                'request' => $report->code, 'image' => $this->png(), 'description' => 'Scherm '.$i,
            ])->assertHasNoErrors();
        }
        DashboardServer::actingAs($this->member)->tool(AddRequestAttachmentTool::class, [
            'request' => $report->code, 'image' => $this->png(), 'description' => 'Eén te veel',
        ])->assertHasErrors(['Hoogstens 5']);

        $this->assertSame(ReportAttachment::MAX_SCREENSHOTS, ReportAttachment::query()->where('kind', 'screenshot')->count());
        $this->assertDatabaseHas('report_comments', ['report_id' => $report->id, 'kind' => 'status', 'body' => 'Schermafbeelding toegevoegd: Scherm 2.']);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.report_screenshot_added', 'user_id' => $this->member->id]);
        $this->assertSame(ReportStatus::Accepted, Report::query()->select(Report::COLUMNS)->findOrFail($report->id)->status);
    }

    public function test_no_screenshot_or_rewrite_once_closed(): void
    {
        $report = $this->bug();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'afgewezen', 'reason' => 'Bestaat al'])->assertHasNoErrors();

        DashboardServer::actingAs($this->member)->tool(AddRequestAttachmentTool::class, [
            'request' => $report->code, 'image' => $this->png(), 'description' => 'Te laat',
        ])->assertHasErrors(['afgesloten']);
        DashboardServer::actingAs($this->member)->tool(UpdateRequestTool::class, [
            'request' => $report->code, 'title' => 'Nieuwe titel',
        ])->assertHasErrors(['afgesloten']);
    }

    public function test_the_reporter_rewrites_their_report_and_an_open_question_stays_open(): void
    {
        $report = $this->bug();
        DashboardServer::actingAs($this->builder)->tool(CommentRequestTool::class, ['request' => $report->code, 'comment' => 'Welke browser?'])->assertHasNoErrors();
        DashboardServer::actingAs($this->builder)->tool(SetRequestStatusTool::class, ['request' => $report->code, 'status' => 'vraag open'])->assertHasNoErrors();

        DashboardServer::actingAs($this->colleague)->tool(UpdateRequestTool::class, ['request' => $report->code, 'title' => 'Kaping'])
            ->assertHasErrors(['Alleen de melder']);
        DashboardServer::actingAs($this->member)->tool(UpdateRequestTool::class, ['request' => $report->code])
            ->assertHasErrors(['niets veranderd']);
        DashboardServer::actingAs($this->member)->tool(UpdateRequestTool::class, [
            'request' => $report->code, 'title' => 'Opslaan faalt in Edge', 'description' => $report->body."\n\n## Browser\nEdge", 'priority' => 'normaal',
        ])->assertHasNoErrors()->assertSee('vraag open');

        $updated = Report::query()->select(Report::COLUMNS)->findOrFail($report->id);
        $this->assertSame('Opslaan faalt in Edge', $updated->title);
        $this->assertStringEndsWith("## Browser\nEdge", $updated->body);
        $this->assertSame('normal', $updated->priority);
        $this->assertSame(ReportStatus::Question, $updated->status);
        $this->assertSame('Melding aangepast: prioriteit, titel, beschrijving.', ReportComment::query()->where('report_id', $report->id)->orderByDesc('created_at')->orderByDesc('id')->value('body'));
        $this->assertSame($updated->code.' · Opslaan faalt in Edge', DB::table('project_tasks')->where('report_id', $report->id)->value('title'));

        // The rewrite is no answer: the open question is still the builder's.
        $detail = app(Reports::class)->detail($updated, $this->member);
        $this->assertIsArray($detail['open_question']);
        $this->assertSame('Welke browser?', $detail['open_question']['body']);
    }
}
