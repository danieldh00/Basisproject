<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\Idea\Idea;
use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\ActivityOverviewTool;
use App\Domains\Mcp\Tools\AddTaskTool;
use App\Domains\Mcp\Tools\CreateIdeaTool;
use App\Domains\Mcp\Tools\CreateProjectTool;
use App\Domains\Mcp\Tools\GetProjectTool;
use App\Domains\Mcp\Tools\GetSkillTool;
use App\Domains\Mcp\Tools\ListIdeasTool;
use App\Domains\Mcp\Tools\ListProjectsTool;
use App\Domains\Mcp\Tools\SearchTool;
use App\Domains\Mcp\Tools\SetTaskDoneTool;
use App\Domains\Mcp\Tools\SetTaskStatusTool;
use App\Domains\Mcp\Tools\UpdateProjectTool;
use App\Domains\Project\FetchGithubActivityJob;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectWork;
use App\Domains\Project\SyncGithubIssuesJob;
use App\Domains\Project\Task;
use App\Domains\Report\Reports;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class McpToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
    }

    private function project(string $name = 'Dashboard', string $status = 'active'): Project
    {
        return Project::findForApi(Project::query()->create(['name' => $name, 'status' => $status])->id);
    }

    private function task(Project $project, string $title, ?int $issue = null): Task
    {
        $task = new Task(['title' => $title]);
        $task->project_id = $project->id;
        $task->position = Task::nextPosition($project->id);
        $task->github_issue_number = $issue;
        $task->save();

        return $task;
    }

    public function test_all_tools_are_registered(): void
    {
        DashboardServer::actingAs($this->owner)->tools()->assertRegistered([
            ListProjectsTool::class, GetProjectTool::class, ListIdeasTool::class, ActivityOverviewTool::class, AddTaskTool::class,
            SetTaskDoneTool::class, SetTaskStatusTool::class, UpdateProjectTool::class, CreateIdeaTool::class, SearchTool::class, CreateProjectTool::class,
        ]);
    }

    public function test_create_project_uses_defaults_and_is_audited(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateProjectTool::class, ['name' => '  Dashboard  ', 'description' => ''])
            ->assertOk()->assertSee(['PRJ-', 'Dashboard', 'planned']);

        $project = Project::query()->where('name', 'Dashboard')->sole();
        $this->assertSame('planned', $project->status->value);
        $this->assertSame('normal', $project->priority->value);
        $this->assertNull($project->description);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.project_created', 'user_id' => $this->owner->id]);
    }

    public function test_create_project_with_all_fields_starts_github_jobs(): void
    {
        Queue::fake();

        DashboardServer::actingAs($this->owner)->tool(CreateProjectTool::class, [
            'name' => 'Lijsten', 'description' => 'Boodschappen', 'status' => 'active', 'priority' => 'high',
            'progress' => 20, 'github_repo' => 'voorbeeld/lijsten',
        ])->assertOk()->assertSee(['Lijsten', 'voorbeeld/lijsten']);

        $this->assertDatabaseHas('projects', ['name' => 'Lijsten', 'status' => 'active', 'priority' => 'high', 'progress' => 20]);
        Queue::assertPushed(SyncGithubIssuesJob::class);
        Queue::assertPushed(FetchGithubActivityJob::class);
    }

    public function test_create_project_rejects_invalid_input(): void
    {
        foreach ([
            ['name' => ''],
            ['name' => Str::repeat('x', 201)],
            ['name' => 'Ok', 'status' => 'onbekend'],
            ['name' => 'Ok', 'priority' => 'dringend'],
            ['name' => 'Ok', 'progress' => 101],
            ['name' => 'Ok', 'github_repo' => 'geen repo'],
            ['name' => 'Ok', 'github_repo' => 'iemand/..'],
        ] as $arguments) {
            DashboardServer::actingAs($this->owner)->tool(CreateProjectTool::class, $arguments)->assertHasErrors();
        }

        $this->assertSame(0, Project::query()->count());
        $this->assertDatabaseMissing('audit_log', ['event' => 'mcp.project_created']);
    }

    public function test_list_projects_filters_by_status_and_skips_archived(): void
    {
        $this->project('Actief project');
        $this->project('Gepland project', 'planned');
        $archived = $this->project('Oud project');
        $archived->archived_at = now()->toImmutable();
        $archived->save();

        DashboardServer::actingAs($this->owner)->tool(ListProjectsTool::class, ['status' => 'active'])
            ->assertOk()->assertSee('Actief project')->assertDontSee(['Gepland project', 'Oud project']);
        DashboardServer::actingAs($this->owner)->tool(ListProjectsTool::class, ['status' => 'onbekend'])->assertHasErrors();
    }

    public function test_get_project_by_code_returns_tasks(): void
    {
        $project = $this->project();
        $this->task($project, 'Eerste taak');

        DashboardServer::actingAs($this->owner)->tool(GetProjectTool::class, ['project' => strtolower($project->code)])
            ->assertOk()->assertSee(['Dashboard', 'Eerste taak', $project->code]);
        DashboardServer::actingAs($this->owner)->tool(GetProjectTool::class, ['project' => 'PRJ-9999'])
            ->assertHasErrors([__('mcp.project_not_found')]);
        DashboardServer::actingAs($this->owner)->tool(GetProjectTool::class, ['project' => 'geen id'])->assertHasErrors();
    }

    public function test_a_project_is_found_by_name_or_repository_name_but_never_by_a_vague_one(): void
    {
        $aquatech = $this->project('AquaTech Hub');
        $repo = Project::query()->create(['name' => 'Hardlopen', 'github_repo' => 'daniel/Hardlooptool']);
        $this->project('Lijstjes');
        $this->project('Lijstjes app');
        $archived = Project::query()->create(['name' => 'Oud project']);
        $archived->forceFill(['archived_at' => now()])->save();

        $this->assertSame($aquatech->id, ProjectWork::resolve('aquatech hub'));
        $this->assertSame($aquatech->id, ProjectWork::resolve('Aqua-Tech'), 'a unique part of the name, without punctuation');
        $this->assertSame($aquatech->id, ProjectWork::resolve('prj'.$aquatech->number));
        $this->assertSame($repo->id, ProjectWork::resolve('hardlooptool'), 'the repository name');
        $this->assertSame(Project::query()->where('name', 'Lijstjes')->value('id'), ProjectWork::resolve('LIJSTJES'), 'an exact name beats a longer one');
        $this->assertNull(ProjectWork::resolve('lijst'), 'two projects contain it');
        $this->assertNull(ProjectWork::resolve('Oud project'), 'archived projects are not matched by name');
        $this->assertNull(ProjectWork::resolve('a'));
        $this->assertSame($aquatech->id, ProjectWork::resolve($aquatech->code.' '.$aquatech->name), 'a line from the choices');
        $this->assertNull(ProjectWork::resolve('AquaTech', [$repo->id]), 'outside the allowed projects');
        $this->assertNull(ProjectWork::resolve($aquatech->code, [$repo->id]));

        DashboardServer::actingAs($this->owner)->tool(AddTaskTool::class, ['project' => 'AquaTech', 'title' => 'Via naam'])
            ->assertOk()->assertSee('Via naam')->assertSee($aquatech->code.' '.$aquatech->name);
        $this->assertDatabaseHas('project_tasks', ['project_id' => $aquatech->id, 'title' => 'Via naam']);
    }

    public function test_add_task_appends_and_is_audited(): void
    {
        $project = $this->project();
        $this->task($project, 'Bestaand');

        DashboardServer::actingAs($this->owner)->tool(AddTaskTool::class, ['project' => $project->id, 'title' => '  Nieuwe taak  '])
            ->assertOk()->assertSee('Nieuwe taak');

        $task = Task::query()->where('title', 'Nieuwe taak')->firstOrFail();
        $this->assertSame(1, $task->position);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.task_added', 'user_id' => $this->owner->id]);
    }

    public function test_add_task_with_a_section_reuses_or_creates_it(): void
    {
        $project = $this->project();
        $this->task($project, 'Los');

        DashboardServer::actingAs($this->owner)->tool(AddTaskTool::class, ['project' => $project->code, 'title' => 'Switch plaatsen', 'section' => 'Woning'])->assertOk();
        DashboardServer::actingAs($this->owner)->tool(AddTaskTool::class, ['project' => $project->code, 'title' => 'AP plaatsen', 'section' => 'woning'])->assertOk();

        $this->assertSame(1, DB::table('project_task_sections')->where('project_id', $project->id)->count());
        $sectionId = DB::table('project_task_sections')->where('project_id', $project->id)->value('id');
        $this->assertSame(2, Task::query()->where('section_id', $sectionId)->count());
        DashboardServer::actingAs($this->owner)->tool(GetProjectTool::class, ['project' => $project->code])->assertOk()->assertSee('Woning');
    }

    public function test_add_task_with_a_status_and_a_description(): void
    {
        $project = $this->project();

        DashboardServer::actingAs($this->owner)->tool(AddTaskTool::class, ['project' => $project->code, 'title' => 'Kabels', 'status' => 'doing', 'description' => 'Cat6 trekken'])
            ->assertOk()->assertSee('"status":"doing"');
        $this->assertDatabaseHas('project_tasks', ['project_id' => $project->id, 'stage' => 'doing', 'description' => 'Cat6 trekken']);
        DashboardServer::actingAs($this->owner)->tool(AddTaskTool::class, ['project' => $project->code, 'title' => 'x', 'status' => 'done'])->assertHasErrors();
    }

    public function test_add_task_at_the_limit_leaves_no_new_section_behind(): void
    {
        $project = $this->project();
        $now = now();
        Task::query()->insert(array_map(fn (int $i): array => [
            'id' => (string) Str::uuid(), 'project_id' => $project->id, 'title' => "Taak {$i}", 'position' => $i,
            'created_at' => $now, 'updated_at' => $now,
        ], range(1, Task::MAX_PER_PROJECT)));

        DashboardServer::actingAs($this->owner)->tool(AddTaskTool::class, ['project' => $project->code, 'title' => 'Te veel', 'section' => 'Nieuw'])
            ->assertHasErrors();
        $this->assertSame(0, DB::table('project_task_sections')->where('project_id', $project->id)->count());
    }

    public function test_set_task_done_marks_and_reopens(): void
    {
        $project = $this->project();
        $task = $this->task($project, 'Afvinken');

        DashboardServer::actingAs($this->owner)->tool(SetTaskDoneTool::class, ['project' => $project->code, 'task' => $task->id, 'done' => true])->assertOk();
        $this->assertNotNull($task->refresh()->done_at);
        DashboardServer::actingAs($this->owner)->tool(SetTaskDoneTool::class, ['project' => $project->code, 'task' => $task->id, 'done' => false])->assertOk();
        $this->assertNull($task->refresh()->done_at);
        $this->assertSame(2, DB::table('audit_log')->where('event', 'mcp.task_done_set')->count());
    }

    public function test_github_issue_tasks_stay_read_only(): void
    {
        $project = $this->project();
        $task = $this->task($project, 'Issue', 12);

        DashboardServer::actingAs($this->owner)->tool(SetTaskDoneTool::class, ['project' => $project->code, 'task' => $task->id, 'done' => true])
            ->assertHasErrors(['#12']);
        $this->assertNull($task->refresh()->done_at);
        $this->assertDatabaseMissing('audit_log', ['event' => 'mcp.task_done_set']);
    }

    public function test_set_task_status_moves_a_task_between_columns(): void
    {
        $project = $this->project();
        $task = $this->task($project, 'Verplaatsen');

        DashboardServer::actingAs($this->owner)->tool(SetTaskStatusTool::class, ['project' => $project->code, 'task' => $task->id, 'status' => 'waiting'])
            ->assertOk()->assertSee('"status":"waiting"');
        $this->assertSame('waiting', $task->refresh()->stage);
        DashboardServer::actingAs($this->owner)->tool(SetTaskStatusTool::class, ['project' => $project->code, 'task' => $task->id, 'status' => 'done'])->assertOk();
        $this->assertNotNull($task->refresh()->done_at);
        DashboardServer::actingAs($this->owner)->tool(SetTaskStatusTool::class, ['project' => $project->code, 'task' => $task->id, 'status' => 'kwijt'])
            ->assertHasErrors();
        $this->assertSame(2, DB::table('audit_log')->where('event', 'mcp.task_status_set')->count());
    }

    public function test_set_task_status_respects_github_and_report_tasks(): void
    {
        $project = $this->project();
        $issue = $this->task($project, 'Issue', 14);
        DashboardServer::actingAs($this->owner)->tool(SetTaskStatusTool::class, ['project' => $project->code, 'task' => $issue->id, 'status' => 'doing'])->assertOk();
        $this->assertSame('doing', $issue->refresh()->stage);
        DashboardServer::actingAs($this->owner)->tool(SetTaskStatusTool::class, ['project' => $project->code, 'task' => $issue->id, 'status' => 'done'])
            ->assertHasErrors(['#14']);

        $report = app(Reports::class)->create($this->owner, $project->id, [
            'type' => 'wish', 'priority' => 'normal', 'title' => 'Wens', 'body' => 'Graag', 'page' => null, 'device' => null,
        ], []);
        $card = Task::query()->where('report_id', $report->id)->sole();
        DashboardServer::actingAs($this->owner)->tool(SetTaskStatusTool::class, ['project' => $project->code, 'task' => $card->id, 'status' => 'doing'])
            ->assertHasErrors([__('tasks.report_managed')]);
        $this->assertSame('todo', $card->refresh()->stage);
    }

    public function test_task_of_another_project_is_not_found(): void
    {
        $task = $this->task($this->project('Ander'), 'Van een ander project');

        DashboardServer::actingAs($this->owner)->tool(SetTaskDoneTool::class, ['project' => $this->project()->code, 'task' => $task->id, 'done' => true])
            ->assertHasErrors([__('mcp.task_not_found')]);
        DashboardServer::actingAs($this->owner)->tool(SetTaskDoneTool::class, ['project' => $this->project()->code, 'task' => 'geen-uuid', 'done' => true])
            ->assertHasErrors();
    }

    public function test_update_project_changes_only_given_fields(): void
    {
        $project = $this->project();
        $project->description = 'Oud';
        $project->save();

        DashboardServer::actingAs($this->owner)->tool(UpdateProjectTool::class, ['project' => $project->code, 'status' => 'on_hold', 'progress' => 40])->assertOk();
        $fresh = Project::findForApi($project->id);
        $this->assertSame('on_hold', $fresh->status->value);
        $this->assertSame(40, $fresh->progress);
        $this->assertSame('Oud', $fresh->description);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.project_updated']);

        DashboardServer::actingAs($this->owner)->tool(UpdateProjectTool::class, ['project' => $project->code])->assertHasErrors([__('mcp.nothing_to_change')]);
        DashboardServer::actingAs($this->owner)->tool(UpdateProjectTool::class, ['project' => $project->code, 'progress' => 101])->assertHasErrors();

        // A whole number sent as 50.0 (valid JSON for an integer) is stored, not silently dropped.
        DashboardServer::actingAs($this->owner)->tool(UpdateProjectTool::class, ['project' => $project->code, 'progress' => 50.0])->assertOk();
        $this->assertSame(50, Project::findForApi($project->id)->progress);
    }

    public function test_create_and_list_ideas(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateIdeaTool::class, ['title' => 'Slimme import', 'description' => 'Uit Excel'])->assertOk()->assertSee('IDE-');
        $this->assertSame('Slimme import', Idea::query()->value('title'));
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.idea_created']);

        DashboardServer::actingAs($this->owner)->tool(ListIdeasTool::class)->assertOk()->assertSee('Slimme import');
        DashboardServer::actingAs($this->owner)->tool(CreateIdeaTool::class, ['title' => Str::repeat('x', 201)])->assertHasErrors();
    }

    public function test_search_finds_projects_tasks_and_ideas_and_filters_on_tags(): void
    {
        $project = $this->project('Looptracker');
        $this->task($project, 'Hartslag koppelen');
        Idea::query()->create(['title' => 'Hartslag-statistieken']);
        $this->actingAs($this->owner)->patchJson("/api/projects/{$project->id}", ['tags' => ['hobby']])->assertOk();

        DashboardServer::actingAs($this->owner)->tool(SearchTool::class, ['query' => 'hartslag'])
            ->assertOk()->assertSee(['Hartslag koppelen', 'Hartslag-statistieken', $project->code]);
        DashboardServer::actingAs($this->owner)->tool(SearchTool::class, ['tags' => ['#Hobby']])
            ->assertOk()->assertSee('Looptracker')->assertDontSee('Hartslag-statistieken');
        DashboardServer::actingAs($this->owner)->tool(SearchTool::class, ['query' => 'a'])
            ->assertHasErrors([__('mcp.search_needs_term')]);
        DashboardServer::actingAs($this->owner)->tool(SearchTool::class, ['query' => 'ab', 'tags' => ['a,b']])->assertHasErrors();
    }

    public function test_search_needs_a_trimmed_term_of_two_characters_or_a_tag(): void
    {
        $this->project('Looptracker');

        DashboardServer::actingAs($this->owner)->tool(SearchTool::class, ['query' => '   '])->assertHasErrors();
        DashboardServer::actingAs($this->owner)->tool(SearchTool::class, ['query' => ' a '])->assertHasErrors();

        $this->actingAs($this->owner)->patchJson("/api/projects/{$this->project('Boodschappen')->id}", ['tags' => ['hobby']])->assertOk();
        DashboardServer::actingAs($this->owner)->tool(SearchTool::class, ['query' => 'x', 'tags' => ['hobby']])
            ->assertOk()->assertSee('Boodschappen')->assertDontSee('Looptracker');
    }

    public function test_search_accepts_archived_as_any_boolean_value(): void
    {
        $project = $this->project('Looptracker');
        DB::table('projects')->where('id', $project->id)->update(['archived_at' => now()]);

        DashboardServer::actingAs($this->owner)->tool(SearchTool::class, ['query' => 'loop'])
            ->assertOk()->assertDontSee('Looptracker');
        foreach ([true, 1, '1'] as $archived) {
            DashboardServer::actingAs($this->owner)->tool(SearchTool::class, ['query' => 'loop', 'archived' => $archived])
                ->assertOk()->assertSee('Looptracker');
        }
    }

    public function test_a_recipes_account_reads_its_skills_with_get_skill(): void
    {
        $user = User::factory()->recipes()->withTwoFactor()->create();

        DashboardServer::actingAs($user)->tool(GetSkillTool::class, [])->assertOk()->assertSee(['recept-maken', 'wijn-toevoegen'])->assertDontSee('name: melding-bouwen');
        DashboardServer::actingAs($user)->tool(GetSkillTool::class, ['skill' => 'melding-bouwen'])->assertHasErrors();
    }
}
