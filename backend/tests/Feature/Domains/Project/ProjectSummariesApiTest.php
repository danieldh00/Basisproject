<?php

namespace Tests\Feature\Domains\Project;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Report\Report;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The projects overview (ADR 0036): open tasks per status, open reports, what waits for the viewer and the most
 * important open tasks per project, in a fixed number of queries.
 */
final class ProjectSummariesApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $builder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->member = User::factory()->member()->withTwoFactor()->create(['email' => 'compagnon@example.com']);
        $this->builder = User::factory()->builder()->withTwoFactor()->create(['email' => 'bouwer@example.com']);
    }

    private function project(string $name): Project
    {
        return Project::query()->create(['name' => $name, 'status' => 'active']);
    }

    private function task(Project $project, string $title, string $status = 'todo'): string
    {
        $this->actingAs($this->owner);
        $id = $this->postJson("/api/projects/{$project->id}/tasks", ['title' => $title])->assertCreated()->json('data.id');
        $this->assertIsString($id);
        if ($status !== 'todo') {
            $this->patchJson("/api/projects/{$project->id}/tasks/{$id}", ['status' => $status])->assertOk();
        }

        return $id;
    }

    private function report(Project $project, User $reporter): Report
    {
        return app(Reports::class)->create($reporter, $project->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => 'Knop werkt niet', 'body' => 'Er gebeurt niets.', 'page' => null, 'device' => null,
        ], []);
    }

    /**
     * Fetches the overview and returns a reader for one project's row ("todo", "top_tasks.0.title", ...).
     *
     * @return Closure(string): mixed
     */
    private function summaryOf(Project $project): Closure
    {
        $response = $this->getJson('/api/projects/summaries')->assertOk();
        $ids = $response->json('data.*.project_id');
        $this->assertIsArray($ids);
        $index = array_search($project->id, $ids, true);
        $this->assertIsInt($index, 'Project niet in het overzicht.');

        return fn (string $field): mixed => $response->json("data.{$index}.{$field}");
    }

    /** @return list<mixed> the project ids in the overview */
    private function ids(): array
    {
        $ids = $this->getJson('/api/projects/summaries')->assertOk()->json('data.*.project_id');
        $this->assertIsArray($ids);

        return array_values($ids);
    }

    public function test_counts_open_tasks_per_status_and_leaves_done_and_archived_out(): void
    {
        $project = $this->project('Dashboard');
        $this->task($project, 'Een');
        $this->task($project, 'Twee');
        $this->task($project, 'Bezig', 'doing');
        $this->task($project, 'Wacht', 'waiting');
        $this->task($project, 'Klaar', 'done');
        $archived = $this->project('Oud');
        $this->task($archived, 'Weg');
        $archived->forceFill(['archived_at' => now()])->save();
        $empty = $this->project('Leeg');

        $this->actingAs($this->owner);
        $summary = $this->summaryOf($project);
        $this->assertSame(2, $summary('todo'));
        $this->assertSame(1, $summary('doing'));
        $this->assertSame(1, $summary('waiting'));
        $this->assertSame(0, $summary('reports_open'));
        $this->assertSame(0, $summary('waiting_on_you'));

        $this->assertNotContains($archived->id, $this->ids());
        $none = $this->summaryOf($empty);
        $this->assertSame(0, $none('todo'));
        $this->assertSame([], $none('top_tasks'));
    }

    public function test_top_tasks_put_doing_before_waiting_before_todo_and_stop_at_three(): void
    {
        $project = $this->project('Dashboard');
        $this->task($project, 'Eerste te doen');
        $this->task($project, 'Tweede te doen');
        $this->task($project, 'Wacht op iets', 'waiting');
        $this->task($project, 'Bezig ermee', 'doing');
        $this->task($project, 'Afgerond', 'done');

        $this->actingAs($this->owner);
        $summary = $this->summaryOf($project);
        $this->assertSame(['Bezig ermee', 'Wacht op iets', 'Eerste te doen'], $summary('top_tasks.*.title'));
        $this->assertSame(['doing', 'waiting', 'todo'], $summary('top_tasks.*.status'));
        // Every task is a report (ADR 0057): it has a code, but nobody waits on it.
        $this->assertNotNull($summary('top_tasks.0.report.code'));
        $this->assertNull($summary('top_tasks.0.report.waiting_on'));
    }

    public function test_reports_count_and_a_question_for_the_reporter_comes_first_for_them_only(): void
    {
        $project = $this->project('AquaTech');
        app(ProjectMembers::class)->sync($this->member->id, [$project->id]);
        app(ProjectMembers::class)->sync($this->builder->id, [$project->id]);
        $this->task($project, 'Iets bezig', 'doing');
        $asked = $this->report($project, $this->member);
        $this->report($project, $this->member);
        $closed = $this->report($project, $this->member);
        app(Reports::class)->setStatus($this->owner, $closed, ReportStatus::Rejected, null, 'Bestaat al.');
        app(Reports::class)->comment($this->builder, $asked, 'Welke knop?');
        app(Reports::class)->setStatus($this->builder, $asked, ReportStatus::Question, null, null);

        $this->actingAs($this->member);
        $mine = $this->summaryOf($project);
        $this->assertSame(2, $mine('reports_open'));
        $this->assertSame(1, $mine('waiting_on_you'));
        $this->assertSame($asked->id, $mine('top_tasks.0.report.id'));
        $this->assertSame($asked->code, $mine('top_tasks.0.report.code'));
        $this->assertSame('you', $mine('top_tasks.0.report.waiting_on'));

        // For the owner the question waits on the reporter, so "bezig" comes first.
        $this->actingAs($this->owner);
        $owner = $this->summaryOf($project);
        $this->assertSame(2, $owner('reports_open'));
        $this->assertSame(0, $owner('waiting_on_you'));
        $this->assertSame('Iets bezig', $owner('top_tasks.0.title'));
    }

    public function test_a_test_of_a_task_nobody_filed_waits_for_the_owner_and_the_tester(): void
    {
        $project = $this->project('Dashboard');
        app(ProjectMembers::class)->sync($this->member->id, [$project->id]);
        app(ProjectMembers::class)->sync($this->builder->id, [$project->id]);
        $this->task($project, 'Iets bezig', 'doing');
        $task = Report::query()->select(['id', 'project_id', 'number', 'reporter_id', 'status', 'stage'])->findOrFail($this->task($project, 'Eigen taak'));
        $task->status = ReportStatus::Testing;
        $task->stage = 'waiting';
        $task->save();

        $this->actingAs($this->owner);
        $owner = $this->summaryOf($project);
        $this->assertSame(0, $owner('reports_open'));
        $this->assertSame(1, $owner('waiting_on_you'));
        $this->assertSame('Eigen taak', $owner('top_tasks.0.title'));

        // A member who is no tester has nothing to do here; a tester has.
        $this->actingAs($this->member);
        $this->assertSame(0, $this->summaryOf($project)('waiting_on_you'));
        DB::table('project_members')->where('user_id', $this->member->id)->update(['is_tester' => true]);
        $this->assertSame(1, $this->summaryOf($project)('waiting_on_you'));
    }

    public function test_a_member_only_sees_shared_projects_and_a_builder_is_refused(): void
    {
        $shared = $this->project('Gedeeld');
        $other = $this->project('Niet gedeeld');
        app(ProjectMembers::class)->sync($this->member->id, [$shared->id]);

        $this->actingAs($this->member);
        $this->assertSame([$shared->id], $this->ids());
        $this->assertNotContains($other->id, $this->ids());

        $this->actingAs($this->builder)->getJson('/api/projects/summaries')->assertForbidden();
    }

    public function test_requires_a_session(): void
    {
        $this->getJson('/api/projects/summaries')->assertUnauthorized();
    }

    public function test_the_number_of_queries_does_not_grow_with_the_projects(): void
    {
        foreach (['A', 'B'] as $name) {
            $this->task($this->project($name), 'Taak');
        }
        $this->actingAs($this->owner);
        DB::enableQueryLog();
        $this->getJson('/api/projects/summaries')->assertOk();
        $few = count(DB::getQueryLog());
        DB::flushQueryLog();

        foreach (['C', 'D', 'E', 'F'] as $name) {
            $project = $this->project($name);
            $this->task($project, 'Taak');
            $this->report($project, $this->owner);
        }
        $this->actingAs($this->owner);
        DB::flushQueryLog();
        $this->getJson('/api/projects/summaries')->assertOk();
        // Reports add the card and reporter-name queries once, not per project.
        $this->assertLessThanOrEqual($few + 2, count(DB::getQueryLog()));
    }
}
