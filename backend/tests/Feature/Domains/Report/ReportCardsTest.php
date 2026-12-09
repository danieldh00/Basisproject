<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Project\Task;
use App\Domains\Report\Report;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Reports as cards on the task board and the open question (ADR 0033): every report gets one task whose status follows
 * the report, the card is managed by its report, and the conversation says which question waits for whom.
 */
final class ReportCardsTest extends TestCase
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

    private function file(string $title = 'Knop werkt niet'): Report
    {
        return app(Reports::class)->create($this->member, $this->project->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => $title, 'body' => 'Na opslaan gebeurt er niets.', 'page' => null, 'device' => null,
        ], []);
    }

    private function card(Report $report): Task
    {
        return Task::query()->select(Task::COLUMNS)->where('report_id', $report->id)->sole();
    }

    /** The builder asks a question the way TAK-0002 did it: first the comment, then the status. */
    private function ask(Report $report, string $question = 'Welke knop bedoel je?'): Report
    {
        $reports = app(Reports::class);
        $reports->comment($this->builder, $report, $question);

        return $reports->setStatus($this->builder, $report, ReportStatus::Question, null, null);
    }

    public function test_a_new_report_becomes_a_card_on_its_board(): void
    {
        $report = $this->file();
        $card = $this->card($report);

        $this->assertSame($report->code.' · Knop werkt niet', $card->title);
        $this->assertSame('todo', $card->stage);
        $this->assertNull($card->done_at);

        $this->actingAs($this->owner)->getJson("/api/projects/{$this->project->id}/tasks")->assertOk()
            ->assertJsonPath('data.0.report_id', $report->id)
            ->assertJsonPath("reports.{$report->id}.code", $report->code)
            ->assertJsonPath("reports.{$report->id}.status", 'akkoord')
            ->assertJsonPath("reports.{$report->id}.reporter", 'Compagnon')
            ->assertJsonPath("reports.{$report->id}.waiting_on", null);
    }

    public function test_the_card_follows_the_report_status(): void
    {
        $reports = app(Reports::class);
        $report = $this->file();

        $report = $this->ask($report);
        $this->assertSame('waiting', $this->card($report)->stage);
        $report = $reports->comment($this->member, $report, 'De opslaanknop.');
        $this->assertSame('todo', $this->card($report)->stage);
        $report = $reports->setStatus($this->builder, $report, ReportStatus::Building, null, null);
        $this->assertSame('doing', $this->card($report)->stage);
        $report = $reports->linkPr($this->builder, $report, 12, null);
        $this->assertSame('doing', $this->card($report)->stage);
        $report = $reports->setStatus($this->builder, $report, ReportStatus::Done, '1.2.3', null);
        $this->assertNotNull($this->card($report)->done_at);
        $report = $reports->setStatus($this->owner, $report, ReportStatus::Accepted, null, null);
        $card = $this->card($report);
        $this->assertNull($card->done_at);
        $this->assertSame('todo', $card->stage);
    }

    public function test_the_card_cannot_be_moved_edited_or_deleted_by_hand(): void
    {
        $report = $this->file();
        $card = $this->card($report);
        $url = "/api/projects/{$this->project->id}/tasks/{$card->id}";

        $this->actingAs($this->owner)->patchJson($url, ['status' => 'doing'])->assertUnprocessable()
            ->assertJsonPath('errors.status.0', __('tasks.report_managed'));
        $this->patchJson($url, ['done' => true])->assertUnprocessable();
        $this->patchJson($url, ['title' => 'Andere titel'])->assertUnprocessable();
        $this->deleteJson($url)->assertUnprocessable();
        $this->assertSame('todo', $card->refresh()->stage);

        // Its place on the board is ours: a section works.
        $section = $this->postJson("/api/projects/{$this->project->id}/task-sections", ['name' => 'Meldingen'])->assertCreated()->json('data.id');
        $this->postJson("{$url}/move", ['section_id' => $section])->assertOk()->assertJsonPath('data.section_id', $section);
    }

    public function test_the_open_question_says_who_asked_and_who_answers(): void
    {
        $report = $this->ask($this->file());

        $this->actingAs($this->member)->getJson("/api/reports/{$report->id}")->assertOk()
            ->assertJsonPath('data.waiting_on', 'you')
            ->assertJsonPath('data.open_question.body', 'Welke knop bedoel je?')
            ->assertJsonPath('data.open_question.asked_by', 'AquaTech-bouwer')
            ->assertJsonPath('data.open_question.asked_by_role', 'builder')
            ->assertJsonPath('data.task_id', $this->card($report)->id);
        $this->actingAs($this->owner)->getJson("/api/reports/{$report->id}")->assertOk()
            ->assertJsonPath('data.waiting_on', 'reporter')
            ->assertJsonPath('data.reporter', 'Compagnon');
        $this->getJson('/api/reports')->assertOk()
            ->assertJsonPath('data.0.waiting_on', 'reporter')
            ->assertJsonPath('data.0.reporter', 'Compagnon')
            ->assertJsonPath('data.0.project_id', $this->project->id);
        $this->getJson("/api/projects/{$this->project->id}/tasks")->assertJsonPath("reports.{$report->id}.waiting_on", 'reporter');
        $this->actingAs($this->member)->getJson('/api/reports')->assertJsonPath('data.0.waiting_on', 'you');

        // Answered: no open question any more.
        $this->postJson("/api/reports/{$report->id}/comments", ['body' => 'De opslaanknop.'])->assertOk()
            ->assertJsonPath('data.open_question', null)
            ->assertJsonPath('data.waiting_on', null)
            ->assertJsonPath('data.status', 'akkoord');
    }

    public function test_a_question_asked_after_the_status_change_is_found_too(): void
    {
        $reports = app(Reports::class);
        $report = $this->file();
        $reports->comment($this->builder, $report, 'Oude opmerking voor de vraag.');
        $reports->setStatus($this->builder, $report, ReportStatus::Building, null, null);
        $report = $reports->setStatus($this->owner, $report->refresh(), ReportStatus::Accepted, null, null);
        $report = $reports->setStatus($this->builder, $report, ReportStatus::Question, null, null);
        $reports->comment($this->builder, $report, 'Op welke pagina?');

        $this->actingAs($this->member)->getJson("/api/reports/{$report->id}")->assertOk()
            ->assertJsonPath('data.status', 'vraag open')
            ->assertJsonPath('data.open_question.body', 'Op welke pagina?');
    }

    public function test_a_question_with_only_options_has_no_text(): void
    {
        $report = $this->file();
        app(Reports::class)->setStatus($this->builder, $report, ReportStatus::Question, null, null);

        $this->actingAs($this->member)->getJson("/api/reports/{$report->id}")->assertOk()
            ->assertJsonPath('data.open_question.body', null)
            ->assertJsonPath('data.open_question.asked_by', 'AquaTech-bouwer');
    }

    public function test_a_reason_with_the_status_change_is_the_question(): void
    {
        $report = $this->file();
        $reports = app(Reports::class);
        $reports->comment($this->builder, $report, 'Ik kijk ernaar.');
        $reports->setStatus($this->builder, $report, ReportStatus::Question, null, 'Welke knop bedoel je?');

        $this->actingAs($this->member)->getJson("/api/reports/{$report->id}")->assertOk()
            ->assertJsonPath('data.waiting_on', 'you')
            ->assertJsonPath('data.open_question.body', 'Welke knop bedoel je?')
            ->assertJsonPath('data.open_question.asked_by', 'AquaTech-bouwer');
    }

    public function test_a_full_board_still_takes_the_report_without_a_card(): void
    {
        $now = now();
        Task::query()->insert(array_map(fn (int $i): array => [
            'id' => (string) Str::uuid(), 'project_id' => $this->project->id, 'title' => "Taak {$i}", 'position' => $i,
            'created_at' => $now, 'updated_at' => $now,
        ], range(1, Task::MAX_PER_PROJECT)));

        $report = $this->ask($this->file());

        $this->assertSame(ReportStatus::Question, $report->status);
        $this->assertSame(0, Task::query()->where('report_id', $report->id)->count());
        $this->actingAs($this->member)->getJson("/api/reports/{$report->id}")->assertOk()
            ->assertJsonPath('data.task_id', null)
            ->assertJsonPath('data.open_question.body', 'Welke knop bedoel je?');
    }

    public function test_the_status_line_and_its_pattern_belong_together(): void
    {
        $pattern = Reports::statusLinePattern(ReportStatus::Question);
        $this->assertSame(1, preg_match($pattern, Reports::statusLine(ReportStatus::Accepted, ReportStatus::Question, null), $plain));
        $this->assertArrayNotHasKey(1, $plain);
        $this->assertSame(1, preg_match($pattern, Reports::statusLine(ReportStatus::Building, ReportStatus::Question, 'Welke (linker) knop?'), $noted));
        $this->assertSame('Welke (linker) knop?', $noted[1]);
        $this->assertSame(0, preg_match($pattern, Reports::statusLine(ReportStatus::Question, ReportStatus::Accepted, null)));
        $this->assertStringStartsNotWith('Status:', Reports::OPTION_PREFIX);
    }

    public function test_a_member_sees_the_card_details_only_for_shared_projects(): void
    {
        $report = $this->file();
        $other = Project::query()->create(['name' => 'Privé', 'status' => 'active']);

        $this->actingAs($this->member)->getJson("/api/projects/{$this->project->id}/tasks")->assertOk()
            ->assertJsonPath("reports.{$report->id}.mine", true);
        $this->getJson("/api/projects/{$other->id}/tasks")->assertNotFound();
    }
}
