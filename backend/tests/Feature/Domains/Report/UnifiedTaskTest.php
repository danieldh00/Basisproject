<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Project\Task;
use App\Domains\Report\Report;
use App\Domains\Report\ReportException;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Melding and task are one item (ADR 0055, 0057): every task has a code, a status, a conversation and screenshots,
 * and the Taken screen reads them all through /api/reports.
 */
final class UnifiedTaskTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create(['name' => 'Daniël']);
        $this->member = User::factory()->member()->withTwoFactor()->create(['name' => 'Compagnon', 'email' => 'compagnon@example.com']);
        $this->project = Project::findForApi(Project::query()->create(['name' => 'AquaTech', 'status' => 'active'])->id);
        app(ProjectMembers::class)->sync($this->member->id, [$this->project->id]);
    }

    private function ownTask(string $title = 'Offerte-export bouwen', ?string $description = 'Als Excel.'): string
    {
        $id = $this->actingAs($this->owner)->postJson("/api/projects/{$this->project->id}/tasks", ['title' => $title, 'description' => $description])
            ->assertCreated()->json('data.id');
        $this->assertIsString($id);

        return $id;
    }

    public function test_an_ordinary_task_is_a_report_without_reporter_type_or_priority(): void
    {
        $id = $this->ownTask();

        $this->getJson("/api/reports/{$id}")->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.status', 'akkoord')
            ->assertJsonPath('data.reported', false)
            ->assertJsonPath('data.reporter', null)
            ->assertJsonPath('data.type', null)
            ->assertJsonPath('data.priority', null)
            ->assertJsonPath('data.body', 'Als Excel.')
            ->assertJsonPath('data.waiting_on', null);
        $code = $this->getJson("/api/reports/{$id}")->json('data.code');
        $this->assertIsString($code);
        $this->assertMatchesRegularExpression('/^TAK-\d{4,}$/', $code);

        $this->getJson('/api/reports')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.reported', false);
        // The board shows the same code and status on the card.
        $this->getJson("/api/projects/{$this->project->id}/tasks")->assertOk()
            ->assertJsonPath("reports.{$id}.status", 'akkoord')
            ->assertJsonPath("reports.{$id}.reported", false);
    }

    public function test_the_board_status_and_the_request_status_move_together(): void
    {
        $id = $this->ownTask();
        $url = "/api/projects/{$this->project->id}/tasks/{$id}";

        foreach (['doing' => 'in bouw', 'waiting' => 'vraag open', 'todo' => 'akkoord', 'done' => 'klaar'] as $board => $label) {
            $this->patchJson($url, ['status' => $board])->assertOk();
            $this->getJson("/api/reports/{$id}")->assertJsonPath('data.status', $label);
        }
        $this->patchJson($url, ['done' => false])->assertOk();
        $this->getJson("/api/reports/{$id}")->assertJsonPath('data.status', 'akkoord');
    }

    public function test_the_owner_talks_about_an_ordinary_task_and_the_card_counts_the_replies(): void
    {
        $id = $this->ownTask();

        $this->postJson("/api/reports/{$id}/comments", ['body' => 'Welke kolommen?'])->assertOk()
            ->assertJsonPath('data.comments.0.body', 'Welke kolommen?')
            ->assertJsonPath('data.comments.0.via', 'dashboard');
        $this->assertSame(1, Task::query()->whereKey($id)->value('comment_count'));
        $this->getJson("/api/projects/{$this->project->id}/tasks")->assertJsonPath('data.0.comment_count', 1);
    }

    public function test_the_filters_van_melders_and_klaar_can_be_told_apart(): void
    {
        $own = $this->ownTask('Eigen taak');
        $filed = app(Reports::class)->create($this->member, $this->project->id, [
            'type' => 'bug', 'priority' => 'high', 'title' => 'Knop werkt niet', 'body' => 'Niets gebeurt.', 'page' => null, 'device' => null,
        ], []);

        $this->actingAs($this->owner)->getJson('/api/reports')->assertOk()->assertJsonCount(2, 'data');
        $reported = [];
        /** @var list<array{id: string, reported: bool}> $rows */
        $rows = $this->getJson('/api/reports')->json('data');
        foreach ($rows as $row) {
            $reported[$row['id']] = $row['reported'];
        }
        $this->assertFalse($reported[$own]);
        $this->assertTrue($reported[$filed->id]);

        $this->patchJson("/api/projects/{$this->project->id}/tasks/{$own}", ['done' => true])->assertOk();
        $this->getJson('/api/reports?status=closed')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own);
    }

    public function test_a_task_a_reporter_filed_still_follows_its_conversation(): void
    {
        $filed = app(Reports::class)->create($this->member, $this->project->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => 'Knop', 'body' => 'Kapot.', 'page' => null, 'device' => null,
        ], []);

        $this->actingAs($this->owner)->patchJson("/api/projects/{$this->project->id}/tasks/{$filed->id}", ['status' => 'doing'])
            ->assertUnprocessable()->assertJsonPath('errors.status.0', __('tasks.report_managed'));
    }

    public function test_a_member_sees_and_answers_tasks_of_a_shared_project_only(): void
    {
        $shared = $this->ownTask('Zichtbaar');
        $private = Project::query()->create(['name' => 'Privé', 'status' => 'active']);
        $hidden = $this->postJson("/api/projects/{$private->id}/tasks", ['title' => 'Verborgen'])->assertCreated()->json('data.id');
        $this->assertIsString($hidden);

        $this->actingAs($this->member)->getJson('/api/reports')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $shared);
        $this->getJson("/api/reports/{$hidden}")->assertNotFound();
        $this->postJson("/api/reports/{$hidden}/comments", ['body' => 'x'])->assertNotFound();
    }

    public function test_a_waiting_task_without_reporter_waits_on_nobody_and_can_be_done_without_a_version(): void
    {
        $id = $this->ownTask();
        $this->patchJson("/api/projects/{$this->project->id}/tasks/{$id}", ['status' => 'waiting'])->assertOk();
        $this->getJson("/api/reports/{$id}")->assertJsonPath('data.status', 'vraag open')->assertJsonPath('data.waiting_on', null)->assertJsonPath('data.open_question', null);

        $report = app(Reports::class)->find($this->owner, $id);
        $this->assertNotNull($report);
        $done = app(Reports::class)->setStatus($this->owner, $report, ReportStatus::Building, null, null);
        $done = app(Reports::class)->setStatus($this->owner, $done, ReportStatus::Done, null, null);
        $this->assertSame('done', $done->status->value);
        $this->assertNotNull(DB::table('project_tasks')->where('id', $id)->value('done_at'));
    }

    public function test_a_github_task_is_closed_reopened_and_renamed_on_github_only(): void
    {
        $id = $this->ownTask('Issue', null);
        DB::table('project_tasks')->where('id', $id)->update(['github_issue_number' => 7]);
        $reports = app(Reports::class);
        $find = fn (): Report => $reports->find($this->owner, $id) ?? throw new \RuntimeException('not found');
        $refused = function (\Closure $change): void {
            try {
                $change();
                $this->fail('refused by the issue');
            } catch (ReportException $e) {
                $this->assertSame('github_managed', $e->key);
            }
        };

        $refused(fn () => $reports->setStatus($this->owner, $find(), ReportStatus::Done, null, null));
        $refused(fn () => $reports->setStatus($this->owner, $find(), ReportStatus::Rejected, null, 'nee'));
        $refused(fn () => $reports->update($this->owner, $find(), ['title' => 'Anders']));
        // Its open statuses are ours, just like the columns of the board.
        $this->assertSame(ReportStatus::Building, $reports->setStatus($this->owner, $find(), ReportStatus::Building, null, null)->status);
        $this->assertSame('high', $reports->update($this->owner, $find(), ['priority' => 'high'])->priority);

        DB::table('project_tasks')->where('id', $id)->update(['status' => 'done', 'done_at' => now()]);
        $refused(fn () => $reports->setStatus($this->owner, $find(), ReportStatus::Accepted, null, null));
        $this->assertDatabaseHas('project_tasks', ['id' => $id, 'title' => 'Issue', 'status' => 'done']);
    }

    public function test_tasks_of_an_archived_project_are_no_open_work(): void
    {
        $reports = app(Reports::class);
        $builder = User::factory()->builder()->withTwoFactor()->create();
        app(ProjectMembers::class)->sync($builder->id, [$this->project->id]);
        $id = $this->ownTask();
        $this->assertCount(1, $reports->list($builder, [], null, null));
        Project::query()->whereKey($this->project->id)->update(['archived_at' => now()]);

        foreach ([$this->owner, $builder] as $user) {
            $this->assertSame([], $reports->list($user, [], null, null));
            $this->assertSame(0, $reports->openCount($user));
            $this->assertSame(0, $reports->waitingCount($user));
        }
        // The owner still reads back what is in the archive; a builder finds nothing to pick up.
        $this->assertCount(1, $reports->list($this->owner, [], null, $this->project->id));
        $this->assertNotNull($reports->find($this->owner, $id));
        $this->assertSame([], $reports->list($builder, [], null, $this->project->id));
        $this->assertNull($reports->find($builder, $id));
    }
}
