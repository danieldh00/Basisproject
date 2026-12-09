<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\GetProjectTool;
use App\Domains\Mcp\Tools\SetTaskStatusTool;
use App\Domains\Mcp\Tools\Tasks\CommentTaskTool;
use App\Domains\Mcp\Tools\Tasks\GetTaskTool;
use App\Domains\Mcp\Tools\Tasks\LinkTaskPrTool;
use App\Domains\Mcp\Tools\Tasks\ListTasksTool;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Project\Task;
use App\Domains\Project\TaskComment;
use App\Domains\Project\TaskQueries;
use App\Domains\Project\TaskStatus;
use App\Domains\Report\Reports;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Builders pick up ordinary tasks from the board (ADR 0037): list, read, move, ask and link a PR, only on the projects
 * they work on. Report cards stay with the report tools.
 */
final class TaskToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $builder;

    private User $member;

    private Project $shared;

    private Project $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->builder = User::factory()->builder()->withTwoFactor()->create(['name' => 'AquaTech-bouwer']);
        $this->member = User::factory()->member()->withTwoFactor()->create();
        $this->shared = Project::findForApi(Project::query()->create(['name' => 'AquaTech', 'status' => 'active'])->id);
        $this->other = Project::findForApi(Project::query()->create(['name' => 'Privé', 'status' => 'active'])->id);
        app(ProjectMembers::class)->sync($this->builder->id, [$this->shared->id]);
        app(ProjectMembers::class)->sync($this->member->id, [$this->shared->id]);
    }

    private function task(Project $project, string $title, TaskStatus $status = TaskStatus::Todo, ?string $description = null): Task
    {
        $task = new Task(['title' => $title]);
        $task->project_id = $project->id;
        $task->position = Task::nextPosition($project->id);
        $task->description = $description;
        $status->applyTo($task);
        $task->save();

        return $task;
    }

    public function test_tools_per_role(): void
    {
        foreach ([ListTasksTool::class, GetTaskTool::class, CommentTaskTool::class, LinkTaskPrTool::class, SetTaskStatusTool::class] as $tool) {
            DashboardServer::actingAs($this->member)->tool($tool, [])->assertNotRegistered();
        }
        DashboardServer::actingAs($this->builder)->tools()->assertRegistered([
            ListTasksTool::class, GetTaskTool::class, CommentTaskTool::class, LinkTaskPrTool::class, SetTaskStatusTool::class,
        ]);
        DashboardServer::actingAs($this->builder)->tool(GetProjectTool::class, [])->assertNotRegistered();
        DashboardServer::actingAs($this->owner)->tools()->assertRegistered([
            ListTasksTool::class, GetTaskTool::class, CommentTaskTool::class, LinkTaskPrTool::class,
        ]);
    }

    public function test_list_tasks_shows_open_tasks_of_own_projects_only_and_skips_report_cards(): void
    {
        $this->task($this->shared, 'Export naar Excel', TaskStatus::Todo, str_repeat('lang ', 100));
        $this->task($this->shared, 'Bezig ermee', TaskStatus::Doing);
        $this->task($this->shared, 'Al klaar', TaskStatus::Done);
        $this->task($this->other, 'Geheime taak');
        app(Reports::class)->create($this->owner, $this->shared->id, [
            'type' => 'wish', 'priority' => 'normal', 'title' => 'Wens van compagnon', 'body' => 'Graag', 'page' => null, 'device' => null,
        ], []);

        DashboardServer::actingAs($this->builder)->tool(ListTasksTool::class, [])
            ->assertOk()->assertSee(['Export naar Excel', 'Bezig ermee', $this->shared->code.' AquaTech', '…'])
            ->assertDontSee(['Al klaar', 'Geheime taak', 'Wens van compagnon']);
        DashboardServer::actingAs($this->builder)->tool(ListTasksTool::class, ['project' => 'aquatech', 'status' => 'doing'])
            ->assertOk()->assertSee('Bezig ermee')->assertDontSee('Export naar Excel');
        DashboardServer::actingAs($this->builder)->tool(ListTasksTool::class, ['project' => 'AquaTech', 'status' => 'done'])
            ->assertOk()->assertSee('Al klaar');
        // A project outside the builder's own is "not found", and the choices only name its own projects.
        DashboardServer::actingAs($this->builder)->tool(ListTasksTool::class, ['project' => $this->other->code])
            ->assertHasErrors(['Project niet gevonden', 'AquaTech'])->assertDontSee('Privé');
        DashboardServer::actingAs($this->owner)->tool(ListTasksTool::class, [])->assertOk()->assertSee(['Export naar Excel', 'Geheime taak']);
    }

    public function test_get_task_gives_full_description_and_conversation(): void
    {
        $task = $this->task($this->shared, 'Export naar Excel', TaskStatus::Todo, str_repeat('lang ', 100).'EINDE');
        DashboardServer::actingAs($this->builder)->tool(CommentTaskTool::class, ['project' => 'AquaTech', 'task' => $task->id, 'text' => 'Welke kolommen?'])
            ->assertOk()->assertHasNoErrors();

        DashboardServer::actingAs($this->builder)->tool(GetTaskTool::class, ['project' => 'AquaTech', 'task' => strtoupper($task->id)])
            ->assertOk()->assertSee(['EINDE', 'Welke kolommen?', 'AquaTech-bouwer', 'mcp', '"comments_truncated":false']);
        // A count above what comes back marks the older replies as left out.
        Task::query()->whereKey($task->id)->update(['comment_count' => 150]);
        DashboardServer::actingAs($this->builder)->tool(GetTaskTool::class, ['project' => 'AquaTech', 'task' => $task->id])
            ->assertOk()->assertSee('"comments_truncated":true');
        $secret = $this->task($this->other, 'Geheim');
        DashboardServer::actingAs($this->builder)->tool(GetTaskTool::class, ['project' => 'AquaTech', 'task' => $secret->id])
            ->assertHasErrors(['Taak niet gevonden']);
        DashboardServer::actingAs($this->builder)->tool(GetTaskTool::class, ['project' => $this->other->code, 'task' => $secret->id])
            ->assertHasErrors(['Project niet gevonden']);
    }

    public function test_comment_task_counts_audits_and_refuses_report_cards_and_other_projects(): void
    {
        $task = $this->task($this->shared, 'Export naar Excel');
        DashboardServer::actingAs($this->builder)->tool(CommentTaskTool::class, ['project' => 'AquaTech', 'task' => $task->id, 'text' => '  Vraag  '])
            ->assertOk();
        $this->assertSame(1, $task->refresh()->comment_count);
        $this->assertDatabaseHas('project_task_comments', ['task_id' => $task->id, 'user_id' => $this->builder->id, 'body' => 'Vraag', 'via' => 'mcp']);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.task_commented', 'user_id' => $this->builder->id]);

        DashboardServer::actingAs($this->builder)->tool(CommentTaskTool::class, ['project' => 'AquaTech', 'task' => $task->id, 'text' => '   '])
            ->assertHasErrors();

        $report = app(Reports::class)->create($this->owner, $this->shared->id, [
            'type' => 'wish', 'priority' => 'normal', 'title' => 'Wens', 'body' => 'Graag', 'page' => null, 'device' => null,
        ], []);
        $card = Task::query()->where('report_id', $report->id)->sole();
        DashboardServer::actingAs($this->builder)->tool(CommentTaskTool::class, ['project' => 'AquaTech', 'task' => $card->id, 'text' => 'x'])
            ->assertHasErrors([__('tasks.report_comments')]);
        DashboardServer::actingAs($this->builder)->tool(GetTaskTool::class, ['project' => 'AquaTech', 'task' => $card->id])
            ->assertHasErrors([__('tasks.report_task')]);

        $secret = $this->task($this->other, 'Geheim');
        DashboardServer::actingAs($this->builder)->tool(CommentTaskTool::class, ['project' => $this->other->code, 'task' => $secret->id, 'text' => 'x'])
            ->assertHasErrors(['Project niet gevonden']);
        $this->assertSame(0, TaskComment::query()->where('task_id', $secret->id)->count());
    }

    public function test_comment_task_stops_at_the_cap(): void
    {
        $task = $this->task($this->shared, 'Vol');
        Task::query()->whereKey($task->id)->update(['comment_count' => TaskComment::MAX_PER_TASK]);

        DashboardServer::actingAs($this->builder)->tool(CommentTaskTool::class, ['project' => 'AquaTech', 'task' => $task->id, 'text' => 'nog één'])
            ->assertHasErrors(['maximum']);
    }

    public function test_builder_moves_a_task_only_on_its_own_projects(): void
    {
        $task = $this->task($this->shared, 'Export naar Excel');
        DashboardServer::actingAs($this->builder)->tool(SetTaskStatusTool::class, ['project' => 'AquaTech', 'task' => $task->id, 'status' => 'waiting'])
            ->assertOk();
        $this->assertSame('waiting', $task->refresh()->stage);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.task_status_set', 'user_id' => $this->builder->id]);

        $secret = $this->task($this->other, 'Geheim');
        DashboardServer::actingAs($this->builder)->tool(SetTaskStatusTool::class, ['project' => $this->other->code, 'task' => $secret->id, 'status' => 'done'])
            ->assertHasErrors(['Project niet gevonden']);
        // The task id of another project under the builder's own project is not found either.
        DashboardServer::actingAs($this->builder)->tool(SetTaskStatusTool::class, ['project' => 'AquaTech', 'task' => $secret->id, 'status' => 'done'])
            ->assertHasErrors(['Taak niet gevonden']);
        $this->assertNull($secret->refresh()->done_at);
    }

    public function test_archived_project_is_not_found_for_a_builder(): void
    {
        $task = $this->task($this->shared, 'Oud werk');
        Project::query()->whereKey($this->shared->id)->update(['archived_at' => now()]);

        DashboardServer::actingAs($this->builder)->tool(GetTaskTool::class, ['project' => $this->shared->code, 'task' => $task->id])
            ->assertHasErrors(['Project niet gevonden']);
        DashboardServer::actingAs($this->builder)->tool(SetTaskStatusTool::class, ['project' => $this->shared->id, 'task' => $task->id, 'status' => 'done'])
            ->assertHasErrors(['Project niet gevonden']);
        DashboardServer::actingAs($this->builder)->tool(ListTasksTool::class, [])->assertOk()->assertDontSee('Oud werk');
        // The owner still reaches an archived project by its code, as with the other owner tools.
        DashboardServer::actingAs($this->owner)->tool(GetTaskTool::class, ['project' => $this->shared->code, 'task' => $task->id])
            ->assertOk()->assertSee('Oud werk');
    }

    public function test_link_task_pr_sets_the_pr_and_moves_an_open_task_to_doing(): void
    {
        $task = $this->task($this->shared, 'Export naar Excel', TaskStatus::Waiting);
        DashboardServer::actingAs($this->builder)->tool(LinkTaskPrTool::class, [
            'project' => 'AquaTech', 'task' => $task->id, 'pr' => 'https://github.com/eigenaar/aquatech/pull/512/',
        ])->assertOk()->assertSee(['512', 'doing']);
        $task->refresh();
        $this->assertSame(512, $task->pr_number);
        $this->assertSame('https://github.com/eigenaar/aquatech/pull/512', $task->pr_url);
        $this->assertSame('doing', $task->stage);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.task_pr_linked', 'user_id' => $this->builder->id]);

        $done = $this->task($this->shared, 'Klaar', TaskStatus::Done);
        DashboardServer::actingAs($this->builder)->tool(LinkTaskPrTool::class, ['project' => 'AquaTech', 'task' => $done->id, 'pr' => '#7'])->assertOk();
        $this->assertNotNull($done->refresh()->done_at);
        $this->assertSame(7, $done->pr_number);

        DashboardServer::actingAs($this->builder)->tool(LinkTaskPrTool::class, ['project' => 'AquaTech', 'task' => $task->id, 'pr' => 'https://example.com/pull/1'])
            ->assertHasErrors([__('reports.pr_invalid')]);

        $report = app(Reports::class)->create($this->owner, $this->shared->id, [
            'type' => 'wish', 'priority' => 'normal', 'title' => 'Wens', 'body' => 'Graag', 'page' => null, 'device' => null,
        ], []);
        $card = Task::query()->where('report_id', $report->id)->sole();
        DashboardServer::actingAs($this->builder)->tool(LinkTaskPrTool::class, ['project' => 'AquaTech', 'task' => $card->id, 'pr' => '3'])
            ->assertHasErrors([__('tasks.report_managed')]);
    }

    public function test_list_marks_a_cut_off_list(): void
    {
        foreach (['Een', 'Twee', 'Drie'] as $title) {
            $this->task($this->shared, $title);
        }
        $queries = app(TaskQueries::class);

        $cut = $queries->list($this->shared->id, [$this->shared->id], null, 2);
        $this->assertTrue($cut['truncated']);
        $this->assertCount(2, $cut['tasks']);
        $this->assertFalse($queries->list($this->shared->id, [$this->shared->id], null, 3)['truncated']);
    }
}
