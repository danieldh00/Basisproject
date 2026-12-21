<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Report\Http\StoreReportRequest;
use App\Domains\Report\Report;
use App\Domains\Report\ReportImage;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Meldingen in the dashboard (ADR 0029): the member files, replies and chooses an option; the owner sees everything
 * and changes the status; a builder has no access to these screens; another project's report does not exist.
 */
final class ReportApiTest extends TestCase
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

    private function png(): string
    {
        $image = imagecreatetruecolor(800, 400);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 140, 200));
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }

    /** Files a report as the member through the API and returns its id. */
    private function file(string $title = 'Knop werkt niet', ?Project $project = null): string
    {
        $id = $this->actingAs($this->member)->postJson('/api/reports', [
            'project' => ($project ?? $this->shared)->id, 'type' => 'bug', 'priority' => 'high', 'title' => $title,
            'body' => 'Na opslaan gebeurt er niets.', 'device' => 'phone', 'screenshots' => [$this->png()],
        ])->assertCreated()->assertJsonPath('data.status', 'akkoord')->assertJsonPath('data.mine', true)->json('data.id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * Adds mockup options as the builder (as MCP would) and returns their attachment ids by label.
     *
     * @return array<string, string>
     */
    private function addOptions(string $reportId, int $count = 2): array
    {
        $reports = app(Reports::class);
        $image = ReportImage::fromBase64($this->png());
        $this->assertIsArray($image);
        for ($i = 0; $i < $count; $i++) {
            $report = $reports->find($this->builder, $reportId);
            $this->assertNotNull($report);
            $reports->addOption($this->builder, $report, 'Variant '.($i + 1), $image, null);
        }
        $attachments = $this->actingAs($this->member)->getJson("/api/reports/{$reportId}")->json('data.attachments');
        $this->assertIsArray($attachments);
        $ids = [];
        foreach ($attachments as $attachment) {
            if (is_array($attachment) && $attachment['kind'] === 'option' && is_string($attachment['label']) && is_string($attachment['id'])) {
                $ids[$attachment['label']] = $attachment['id'];
            }
        }

        return $ids;
    }

    public function test_member_files_a_report_and_sees_it_in_the_inbox(): void
    {
        $id = $this->file();
        $this->getJson('/api/reports')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.mine', true)
            ->assertJsonPath('data.0.priority', 'hoog');
        $this->getJson("/api/reports/{$id}")->assertOk()
            ->assertJsonPath('data.body', 'Na opslaan gebeurt er niets.')
            ->assertJsonPath('data.attachments.0.kind', 'screenshot');
        $this->assertDatabaseHas('audit_log', ['event' => 'reports.created', 'user_id' => $this->member->id]);

        // The owner sees it too, but did not file it.
        $this->actingAs($this->owner)->getJson('/api/reports')->assertOk()->assertJsonPath('data.0.mine', false);
    }

    public function test_another_project_does_not_exist_for_the_member(): void
    {
        $this->actingAs($this->member)->postJson('/api/reports', [
            'project' => $this->other->id, 'type' => 'wish', 'title' => 'x', 'body' => 'y',
        ])->assertNotFound()->assertJsonPath('code', 'project_not_found')
            ->assertJsonPath('message', __('reports.project_unavailable'));
        // An archived project of the member takes no reports either; the screen text, not the MCP one.
        $this->shared->forceFill(['archived_at' => now()])->save();
        $this->postJson('/api/reports', [
            'project' => $this->shared->id, 'type' => 'wish', 'title' => 'x', 'body' => 'y',
        ])->assertNotFound()->assertJsonPath('code', 'project_not_found')
            ->assertJsonPath('message', __('reports.project_unavailable'));
        $this->shared->forceFill(['archived_at' => null])->save();

        $report = app(Reports::class)->create($this->owner, $this->other->id, [
            'type' => 'wish', 'priority' => 'normal', 'title' => 'Geheim', 'body' => 'b', 'page' => null, 'device' => null,
        ], []);
        $this->getJson('/api/reports?status=all')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/reports/{$report->id}")->assertNotFound();
        $this->postJson("/api/reports/{$report->id}/comments", ['body' => 'hoi'])->assertNotFound();
        $this->actingAs($this->owner)->getJson("/api/reports/{$report->id}")->assertOk();
    }

    public function test_attachment_is_served_as_an_image_that_cannot_run(): void
    {
        $id = $this->file();
        $attachment = $this->getJson("/api/reports/{$id}")->json('data.attachments.0.id');
        $this->assertIsString($attachment);

        $response = $this->get("/api/reports/{$id}/attachments/{$attachment}")->assertOk();
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringStartsWith("\x89PNG", (string) $response->getContent());

        // An attachment id of another report is not served under this report.
        $second = $this->file('Tweede');
        $this->get("/api/reports/{$second}/attachments/{$attachment}")->assertNotFound();
    }

    public function test_choosing_an_option_answers_the_question(): void
    {
        $id = $this->file();
        $options = $this->addOptions($id);
        $this->assertSame('vraag open', Report::query()->whereKey($id)->firstOrFail()->status->label());

        $this->actingAs($this->member)->postJson("/api/reports/{$id}/choice", ['attachment' => $options['B']])
            ->assertOk()->assertJsonPath('data.status', 'akkoord');
        $bodies = array_column((array) $this->getJson("/api/reports/{$id}")->json('data.comments'), 'body');
        $this->assertContains('Ik kies optie B: Variant 2.', $bodies);
        $this->assertDatabaseHas('audit_log', ['event' => 'reports.option_chosen', 'user_id' => $this->member->id]);

        // No open question any more: a second choice is refused.
        $this->postJson("/api/reports/{$id}/choice", ['attachment' => $options['A']])
            ->assertStatus(422)->assertJsonPath('code', 'no_open_question');
    }

    public function test_only_the_reporter_or_the_owner_chooses(): void
    {
        $id = $this->file();
        $options = $this->addOptions($id);
        $colleague = User::factory()->member()->withTwoFactor()->create(['email' => 'collega@example.com']);
        app(ProjectMembers::class)->sync($colleague->id, [$this->shared->id]);

        $this->actingAs($colleague)->postJson("/api/reports/{$id}/choice", ['attachment' => $options['A']])
            ->assertForbidden()->assertJsonPath('code', 'choose_not_allowed');
        // A screenshot is no option.
        $screenshot = collect((array) $this->getJson("/api/reports/{$id}")->json('data.attachments'))->firstWhere('kind', 'screenshot');
        $this->assertIsArray($screenshot);
        $this->assertIsString($screenshot['id']);
        $this->actingAs($this->owner)->postJson("/api/reports/{$id}/choice", ['attachment' => $screenshot['id']])
            ->assertStatus(422)->assertJsonPath('code', 'option_not_found');
        $this->postJson("/api/reports/{$id}/choice", ['attachment' => $options['A']])
            ->assertOk()->assertJsonPath('data.status', 'akkoord');
    }

    public function test_reply_of_the_reporter_ends_a_question(): void
    {
        $id = $this->file();
        $this->addOptions($id, 1);
        $this->actingAs($this->member)->postJson("/api/reports/{$id}/comments", ['body' => 'Geen van beide, liever groter.'])
            ->assertOk()->assertJsonPath('data.status', 'akkoord');
        $this->postJson("/api/reports/{$id}/comments", ['body' => ''])->assertStatus(422);
        $this->assertDatabaseHas('audit_log', ['event' => 'reports.commented', 'user_id' => $this->member->id]);
    }

    public function test_only_the_owner_changes_the_status(): void
    {
        $id = $this->file();
        $this->actingAs($this->member)->postJson("/api/reports/{$id}/status", ['status' => 'rejected', 'reason' => 'x'])
            ->assertForbidden()->assertJsonPath('code', 'owner_only');

        $this->actingAs($this->owner)->postJson("/api/reports/{$id}/status", ['status' => 'rejected'])->assertStatus(422);
        $this->postJson("/api/reports/{$id}/status", ['status' => 'rejected', 'reason' => 'Bestaat al als TAK-0001.'])
            ->assertOk()->assertJsonPath('data.status', 'afgewezen')
            ->assertJsonPath('data.rejection_reason', 'Bestaat al als TAK-0001.');
        $this->postJson("/api/reports/{$id}/status", ['status' => 'accepted'])->assertOk()->assertJsonPath('data.status', 'akkoord');
        $this->assertDatabaseHas('audit_log', ['event' => 'reports.status_changed', 'user_id' => $this->owner->id]);
        $this->postJson("/api/reports/{$id}/status", ['status' => 'building'])->assertStatus(422);
    }

    public function test_closed_filter_lists_finished_reports(): void
    {
        $id = $this->file();
        $report = Report::query()->select(Report::COLUMNS)->findOrFail($id);
        app(Reports::class)->setStatus($this->owner, $report, ReportStatus::Rejected, null, 'Dubbel');

        $this->actingAs($this->member)->getJson('/api/reports')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/reports?status=closed')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/reports?status=all')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/reports?status=gesloten')->assertStatus(422);
        $this->getJson("/api/reports?project={$this->other->id}")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_builder_has_no_access_to_the_screens(): void
    {
        $id = $this->file();
        $this->actingAs($this->builder)->getJson('/api/reports')->assertForbidden();
        $this->getJson("/api/reports/{$id}")->assertForbidden();
        $this->postJson("/api/reports/{$id}/comments", ['body' => 'x'])->assertForbidden();
        $option = $this->addOptions($id, 1)['A'];
        $this->actingAs($this->builder)->getJson("/api/reports/{$id}/attachments/{$option}")->assertForbidden();
        $this->postJson("/api/reports/{$id}/choice", ['attachment' => $option])->assertForbidden();
        $this->postJson("/api/reports/{$id}/status", ['status' => 'accepted'])->assertForbidden();
        $this->postJson('/api/reports', ['project' => $this->shared->id, 'type' => 'bug', 'title' => 'x', 'body' => 'y'])->assertForbidden();
    }

    public function test_invalid_input_is_refused(): void
    {
        $this->actingAs($this->member)->postJson('/api/reports', ['project' => $this->shared->id, 'type' => 'klacht', 'title' => 'x', 'body' => 'y'])
            ->assertStatus(422)->assertJsonValidationErrors('type');
        $this->postJson('/api/reports', [
            'project' => $this->shared->id, 'type' => 'bug', 'title' => 'x', 'body' => 'y',
            'screenshots' => [base64_encode('<html><script>alert(1)</script></html>')],
        ])->assertStatus(422)->assertJsonPath('code', 'image_type');
        // Each one fits, together they are too large: refused before anything is decoded.
        $half = str_repeat('A', intdiv(StoreReportRequest::MAX_SCREENSHOT_BASE64, 2) + 4);
        $this->postJson('/api/reports', [
            'project' => $this->shared->id, 'type' => 'bug', 'title' => 'x', 'body' => 'y', 'screenshots' => [$half, $half],
        ])->assertStatus(422)->assertJsonPath('code', 'screenshots_too_large');
        $this->getJson('/api/reports/niet-een-id')->assertNotFound();
        $this->assertSame(0, Report::query()->count());
    }

    public function test_guest_is_refused(): void
    {
        $this->getJson('/api/reports')->assertUnauthorized();
    }

    public function test_the_reporter_adds_a_screenshot_with_a_description_in_the_dashboard(): void
    {
        $id = $this->file();

        $this->actingAs($this->member)->postJson("/api/reports/{$id}/attachments", ['image' => $this->png(), 'description' => 'Na plakken'])
            ->assertCreated()->assertJsonPath('data.attachments.1.title', 'Na plakken')->assertJsonPath('data.attachments.1.kind', 'screenshot');
        $this->assertDatabaseHas('audit_log', ['event' => 'reports.screenshot_added', 'user_id' => $this->member->id]);

        $this->actingAs($this->member)->postJson("/api/reports/{$id}/attachments", ['image' => base64_encode('<html></html>')])
            ->assertStatus(422)->assertJsonPath('code', 'image_type');
        $this->actingAs($this->owner)->postJson("/api/reports/{$id}/attachments", ['image' => $this->png()])->assertCreated();
        $this->actingAs($this->builder)->postJson("/api/reports/{$id}/attachments", ['image' => $this->png()])->assertForbidden();

        $colleague = User::factory()->member()->withTwoFactor()->create(['email' => 'collega@example.com']);
        app(ProjectMembers::class)->sync($colleague->id, [$this->shared->id]);
        $this->actingAs($colleague)->postJson("/api/reports/{$id}/attachments", ['image' => $this->png()])
            ->assertForbidden()->assertJsonPath('code', 'reporter_only');

        $outsider = User::factory()->member()->withTwoFactor()->create(['email' => 'buiten@example.com']);
        $this->actingAs($outsider)->postJson("/api/reports/{$id}/attachments", ['image' => $this->png()])->assertNotFound();
    }
}
