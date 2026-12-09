<?php

namespace Tests\Feature\Domains\Project;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Project\Task;
use App\Domains\Project\TaskComment;
use App\Domains\Project\TaskComments;
use App\Domains\Report\Reports;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The conversation of a task in the SPA (ADR 0037): the owner reads and replies; members get a 403, other projects a 404.
 */
final class TaskCommentApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Project $project;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create(['name' => 'Daniël']);
        $this->project = Project::findForApi(Project::query()->create(['name' => 'AquaTech', 'status' => 'active'])->id);
        $task = new Task(['title' => 'Export naar Excel']);
        $task->project_id = $this->project->id;
        $task->position = 0;
        $task->save();
        $this->task = $task;
    }

    private function url(?string $projectId = null, ?string $taskId = null): string
    {
        return '/api/projects/'.($projectId ?? $this->project->id).'/tasks/'.($taskId ?? $this->task->id).'/comments';
    }

    public function test_owner_reads_and_replies(): void
    {
        $builder = User::factory()->builder()->create(['name' => 'AquaTech-bouwer']);
        app(TaskComments::class)->add($this->project->id, $this->task->id, $builder->id, 'Welke kolommen?', 'mcp');

        $this->actingAs($this->owner)->getJson($this->url())->assertOk()
            ->assertJsonPath('data.0.author', 'AquaTech-bouwer')->assertJsonPath('data.0.via', 'mcp')->assertJsonPath('data.0.body', 'Welke kolommen?');

        $this->actingAs($this->owner)->postJson($this->url(), ['body' => '  Datum en bedrag.  '])->assertCreated()
            ->assertJsonPath('data.author', 'Daniël')->assertJsonPath('data.via', 'dashboard')->assertJsonPath('data.body', 'Datum en bedrag.');
        $this->assertSame(2, $this->task->refresh()->comment_count);

        $this->actingAs($this->owner)->getJson('/api/projects/'.$this->project->id.'/tasks')->assertOk()
            ->assertJsonPath('data.0.comment_count', 2)->assertJsonPath('data.0.pr_number', null);
    }

    public function test_validation_and_unknown_task(): void
    {
        $this->actingAs($this->owner)->postJson($this->url(), ['body' => '   '])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->actingAs($this->owner)->postJson($this->url(), ['body' => str_repeat('x', 5001)])->assertUnprocessable();
        $other = Project::query()->create(['name' => 'Ander', 'status' => 'active']);
        $this->actingAs($this->owner)->getJson($this->url($other->id))->assertNotFound();
        $this->actingAs($this->owner)->postJson($this->url($other->id), ['body' => 'x'])->assertNotFound();
    }

    public function test_full_task_and_report_card_give_a_readable_422(): void
    {
        Task::query()->whereKey($this->task->id)->update(['comment_count' => TaskComment::MAX_PER_TASK]);
        $this->actingAs($this->owner)->postJson($this->url(), ['body' => 'nog één'])->assertUnprocessable()
            ->assertJsonValidationErrors(['comment' => 'maximum']);

        $report = app(Reports::class)->create($this->owner, $this->project->id, [
            'type' => 'wish', 'priority' => 'normal', 'title' => 'Wens', 'body' => 'Graag', 'page' => null, 'device' => null,
        ], []);
        $card = Task::query()->where('report_id', $report->id)->sole();
        $this->actingAs($this->owner)->postJson($this->url(null, $card->id), ['body' => 'x'])->assertUnprocessable()
            ->assertJsonValidationErrors(['comment' => __('tasks.report_comments')]);
    }

    public function test_members_and_builders_are_refused(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        app(ProjectMembers::class)->sync($member->id, [$this->project->id]);

        $this->actingAs($member)->getJson($this->url())->assertForbidden();
        $this->actingAs($member)->postJson($this->url(), ['body' => 'x'])->assertForbidden();

        // A builder works on tasks through MCP only; the SPA route stays closed for them too.
        $builder = User::factory()->builder()->withTwoFactor()->create();
        app(ProjectMembers::class)->sync($builder->id, [$this->project->id]);
        $this->actingAs($builder)->getJson($this->url())->assertForbidden();
        $this->actingAs($builder)->postJson($this->url(), ['body' => 'x'])->assertForbidden();
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson($this->url())->assertUnauthorized();
        $this->postJson($this->url(), ['body' => 'x'])->assertUnauthorized();
    }
}
