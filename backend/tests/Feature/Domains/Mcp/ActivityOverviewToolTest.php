<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\Idea\Idea;
use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\ActivityOverviewTool;
use App\Domains\Project\Project;
use App\Domains\Project\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ActivityOverviewToolTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
    }

    private function project(string $name, string $status = 'active', ?CarbonImmutable $changedAt = null): Project
    {
        $project = Project::query()->create(['name' => $name, 'status' => $status]);
        if ($changedAt !== null) {
            DB::table('projects')->where('id', $project->id)->update(['created_at' => $changedAt, 'updated_at' => $changedAt]);
        }

        return $project;
    }

    private function task(Project $project, string $title, CarbonImmutable $createdAt, ?CarbonImmutable $doneAt = null): void
    {
        $task = new Task(['title' => $title]);
        $task->project_id = $project->id;
        $task->position = Task::nextPosition($project->id);
        $task->save();
        $changedAt = $doneAt ?? $createdAt;
        DB::table('project_tasks')->where('id', $task->id)
            ->update(['created_at' => $createdAt, 'updated_at' => $changedAt, 'done_at' => $doneAt]);
    }

    public function test_counts_activity_in_the_period_and_flags_stalled_projects(): void
    {
        $now = CarbonImmutable::now('UTC');
        $busy = $this->project('Druk project');
        $this->task($busy, 'Deze week af', $now->subDays(20), $now->subDays(2));
        $this->task($busy, 'Lang geleden af', $now->subDays(40), $now->subDays(30));
        $this->task($busy, 'Nieuw en open', $now->subDays(1));
        $quiet = $this->project('Stil project', 'active', $now->subDays(30));
        $this->task($quiet, 'Oude taak', $now->subDays(30));
        $this->project('Gepland zonder activiteit', 'planned', $now->subDays(30));
        $archived = $this->project('Gearchiveerd');
        $this->task($archived, 'Taak in archief', $now->subDays(3), $now->subDay());
        DB::table('projects')->where('id', $archived->id)->update(['archived_at' => $now]);
        Idea::query()->create(['title' => 'Vers idee']);
        $old = Idea::query()->create(['title' => 'Oud idee']);
        DB::table('ideas')->where('id', $old->id)->update(['created_at' => $now->subDays(20)]);

        $response = DashboardServer::actingAs($this->owner)->tool(ActivityOverviewTool::class, [])->assertOk();

        $response->assertStructuredContentPaths([
            'period.days' => 7,
            'period.stall_days' => 14,
            'totals.tasks_done' => 1,
            'totals.tasks_added' => 1,
            'totals.open_tasks' => 2,
            'totals.new_ideas' => 1,
            'totals.stalled_projects' => 1,
            'totals.projects_by_status.active' => 2,
            'totals.projects_by_status.planned' => 1,
            'new_ideas.0.title' => 'Vers idee',
        ])->assertStructuredContentCount(3, 'projects')->assertDontSee(['Gearchiveerd', 'Taak in archief', 'Oud idee', 'Lang geleden af']);

        // Board order: same priority, most recently changed first, then by number.
        $response->assertStructuredContentPaths([
            'projects.0.name' => 'Druk project',
            'projects.0.done_in_period' => 1,
            'projects.0.done_tasks.0.title' => 'Deze week af',
            'projects.0.stalled' => false,
            'projects.1.name' => 'Stil project',
            'projects.1.stalled' => true,
            'projects.2.name' => 'Gepland zonder activiteit',
            'projects.2.stalled' => false,
        ]);
    }

    public function test_a_recent_task_change_keeps_an_old_project_out_of_stalled(): void
    {
        $now = CarbonImmutable::now('UTC');
        $project = $this->project('Oud maar levend', 'active', $now->subDays(30));
        $this->task($project, 'Net gewijzigd', $now->subDays(40), $now->subDays(2));

        DashboardServer::actingAs($this->owner)->tool(ActivityOverviewTool::class, [])->assertOk()
            ->assertStructuredContentPaths([
                'projects.0.stalled' => false,
                'projects.0.last_activity_at' => $now->subDays(2)->utc()->toIso8601ZuluString(),
            ]);
    }

    public function test_a_longer_period_includes_older_work(): void
    {
        $now = CarbonImmutable::now('UTC');
        $project = $this->project('Project');
        $this->task($project, 'Lang geleden af', $now->subDays(40), $now->subDays(30));

        DashboardServer::actingAs($this->owner)->tool(ActivityOverviewTool::class, ['days' => 31])
            ->assertOk()->assertStructuredContentPaths(['period.days' => 31, 'totals.tasks_done' => 1])->assertSee('Lang geleden af');
    }

    public function test_rejects_a_period_outside_the_bounds(): void
    {
        DashboardServer::actingAs($this->owner)->tool(ActivityOverviewTool::class, ['days' => 0])->assertHasErrors();
        DashboardServer::actingAs($this->owner)->tool(ActivityOverviewTool::class, ['days' => 91])->assertHasErrors();
        DashboardServer::actingAs($this->owner)->tool(ActivityOverviewTool::class, ['days' => 'week'])->assertHasErrors();
    }

    public function test_caps_finished_titles_per_project_but_keeps_the_count_exact(): void
    {
        $now = CarbonImmutable::now('UTC');
        $project = $this->project('Veel werk');
        for ($i = 1; $i <= 12; $i++) {
            $this->task($project, "Taak {$i}", $now->subDays(3), $now->subHours($i));
        }

        DashboardServer::actingAs($this->owner)->tool(ActivityOverviewTool::class, [])->assertOk()
            ->assertStructuredContentPath('projects.0.done_in_period', 12)
            ->assertStructuredContentCount(10, 'projects.0.done_tasks')
            ->assertStructuredContentPath('projects.0.done_tasks.0.title', 'Taak 1');
    }

    public function test_counts_all_new_ideas_beyond_the_list_limit(): void
    {
        for ($i = 0; $i <= ActivityOverviewTool::IDEAS_LIMIT; $i++) {
            Idea::query()->create(['title' => "Idee {$i}"]);
        }

        DashboardServer::actingAs($this->owner)->tool(ActivityOverviewTool::class, [])->assertOk()
            ->assertStructuredContentPath('totals.new_ideas', ActivityOverviewTool::IDEAS_LIMIT + 1)
            ->assertStructuredContentCount(ActivityOverviewTool::IDEAS_LIMIT, 'new_ideas');
    }

    public function test_keeps_converted_ideas_in_the_new_ideas(): void
    {
        $idea = Idea::query()->create(['title' => 'Werd een project']);
        $project = $this->project('Uit idee');
        DB::table('ideas')->where('id', $idea->id)
            ->update(['status' => 'converted', 'project_id' => $project->id, 'converted_at' => CarbonImmutable::now('UTC')]);

        DashboardServer::actingAs($this->owner)->tool(ActivityOverviewTool::class, [])->assertOk()
            ->assertStructuredContentPaths([
                'totals.new_ideas' => 1,
                'new_ideas.0.title' => 'Werd een project',
                'new_ideas.0.status' => 'converted',
            ]);
    }

    public function test_uses_a_fixed_number_of_queries_without_select_star(): void
    {
        $now = CarbonImmutable::now('UTC');
        for ($i = 1; $i <= 5; $i++) {
            $project = $this->project("Project {$i}");
            $this->task($project, "Taak {$i}", $now->subDays(2), $now->subDay());
            Idea::query()->create(['title' => "Idee {$i}"]);
        }

        DB::enableQueryLog();
        DashboardServer::actingAs($this->owner)->tool(ActivityOverviewTool::class, [])->assertOk();
        $queries = array_column(DB::getQueryLog(), 'query');

        // Exactly the six of ADR 0023: projects (with task counts), period stats, done tasks, counts per status,
        // new ideas and their count. Nothing else runs: the tool test has no request or auth lookup.
        $this->assertCount(6, $queries, implode("\n", $queries));
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('select *', strtolower($sql));
        }
    }
}
