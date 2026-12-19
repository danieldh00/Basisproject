<?php

namespace Tests\Feature\Domains\Project;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Status and description of a task on the task board (ADR 0031), independent of the project status.
 */
final class TaskStatusApiTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());
    }

    private function project(): Project
    {
        return Project::query()->create(['name' => 'Project '.Str::random(6), 'status' => 'active']);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function task(Project $project, array $input = []): string
    {
        $id = $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Taak', ...$input])->assertCreated()->json('data.id');
        $this->assertIsString($id);

        return $id;
    }

    private function githubTask(Project $project, bool $closed = false): string
    {
        $id = (string) Str::uuid();
        DB::table('project_tasks')->insert(['id' => $id, 'project_id' => $project->id, 'title' => 'Issue', 'position' => 0, 'github_issue_number' => 7, 'done_at' => $closed ? now() : null, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_a_new_task_is_todo_and_can_start_with_a_status_and_a_description(): void
    {
        $project = $this->project();
        $this->owner();

        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Kast'])->assertCreated()
            ->assertJsonPath('data.status', 'todo')->assertJsonPath('data.description', null);
        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Meterkast', 'status' => 'doing', 'description' => '  Groepen tellen  '])
            ->assertCreated()->assertJsonPath('data.status', 'doing')->assertJsonPath('data.description', 'Groepen tellen');
        // A new task cannot start ticked off (also not for members, who may only add).
        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Klaar', 'status' => 'done'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_status_moves_through_the_board_and_done_follows_done_at(): void
    {
        $project = $this->project();
        $this->owner();
        $id = $this->task($project);
        $url = "/api/projects/{$project->id}/tasks/{$id}";

        $this->patchJson($url, ['status' => 'doing'])->assertOk()->assertJsonPath('data.status', 'doing')->assertJsonPath('data.done', false);
        $this->patchJson($url, ['status' => 'waiting'])->assertOk()->assertJsonPath('data.status', 'waiting');
        $doneAt = $this->patchJson($url, ['status' => 'done'])->assertOk()
            ->assertJsonPath('data.status', 'done')->assertJsonPath('data.done', true)->json('data.done_at');
        $this->assertIsString($doneAt);
        // Done again keeps the first time; reopening with the checkbox starts at "te doen" again.
        $this->patchJson($url, ['status' => 'done'])->assertOk()->assertJsonPath('data.done_at', $doneAt);
        $this->patchJson($url, ['done' => false])->assertOk()->assertJsonPath('data.status', 'todo');
        $this->patchJson($url, ['status' => 'doing'])->assertOk();
        $this->patchJson($url, ['done' => true])->assertOk()->assertJsonPath('data.status', 'done');
    }

    public function test_description_can_be_set_and_cleared(): void
    {
        $project = $this->project();
        $this->owner();
        $url = "/api/projects/{$project->id}/tasks/{$this->task($project)}";

        $this->patchJson($url, ['description' => 'Twee kabels'])->assertOk()->assertJsonPath('data.description', 'Twee kabels');
        $this->patchJson($url, ['description' => '   '])->assertOk()->assertJsonPath('data.description', null);
        $this->patchJson($url, ['description' => 'x'])->assertOk();
        $this->patchJson($url, ['description' => null])->assertOk()->assertJsonPath('data.description', null);
    }

    public function test_invalid_status_or_description_is_422(): void
    {
        $project = $this->project();
        $this->owner();
        $url = "/api/projects/{$project->id}/tasks/{$this->task($project)}";

        $this->patchJson($url, ['status' => 'active'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson($url, ['description' => str_repeat('a', 10001)])->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->patchJson($url, ['status' => 'done', 'done' => true])->assertUnprocessable()->assertJsonValidationErrors('done');
        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'x', 'status' => 'klaar'])->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_an_open_github_task_moves_between_open_columns_only(): void
    {
        $project = $this->project();
        $this->owner();
        $url = "/api/projects/{$project->id}/tasks/{$this->githubTask($project)}";

        $this->patchJson($url, ['status' => 'doing'])->assertOk()->assertJsonPath('data.status', 'doing');
        $this->patchJson($url, ['status' => 'done'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson($url, ['description' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('description');
    }

    public function test_a_closed_github_task_stays_done(): void
    {
        $project = $this->project();
        $this->owner();
        $url = "/api/projects/{$project->id}/tasks/{$this->githubTask($project, true)}";

        $this->getJson("/api/projects/{$project->id}/tasks")->assertJsonPath('data.0.status', 'done');
        $this->patchJson($url, ['status' => 'todo'])->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_the_project_counts_tasks_in_progress(): void
    {
        $project = $this->project();
        $this->owner();
        $this->task($project, ['status' => 'doing']);
        $this->task($project, ['status' => 'doing']);
        $this->task($project, ['status' => 'waiting']);
        $done = $this->task($project);
        $this->patchJson("/api/projects/{$project->id}/tasks/{$done}", ['status' => 'done'])->assertOk();

        $this->getJson("/api/projects/{$project->id}")->assertOk()
            ->assertJsonPath('data.tasks_doing', 2)->assertJsonPath('data.tasks_done', 1)->assertJsonPath('data.tasks_total', 4);
    }

    public function test_a_member_adds_a_task_with_a_status_but_cannot_change_it(): void
    {
        $project = $this->project();
        $member = User::factory()->member()->withTwoFactor()->create();
        app(ProjectMembers::class)->sync($member->id, [$project->id]);
        $this->actingAs($member);

        $id = $this->task($project, ['status' => 'waiting', 'description' => 'Melding van een lid']);
        $this->patchJson("/api/projects/{$project->id}/tasks/{$id}", ['status' => 'doing'])->assertForbidden();
        $this->assertDatabaseHas('project_tasks', ['id' => $id, 'stage' => 'waiting']);
        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Meteen klaar', 'status' => 'done'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }
}
