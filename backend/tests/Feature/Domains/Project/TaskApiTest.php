<?php

namespace Tests\Feature\Domains\Project;

use App\Domains\Audit\AuditEntry;
use App\Domains\Project\Project;
use App\Domains\Project\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TaskApiTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): self
    {
        return $this->actingAs(User::factory()->withTwoFactor()->create());
    }

    private function project(): Project
    {
        return Project::query()->create(['name' => 'Project '.Str::random(6)]);
    }

    private function task(Project $project, string $title = 'Taak'): string
    {
        $id = $this->postJson("/api/projects/{$project->id}/tasks", ['title' => $title])->assertCreated()->json('data.id');
        $this->assertIsString($id);

        return $id;
    }

    public function test_create_appends_and_list_keeps_order(): void
    {
        $project = $this->project();
        $this->owner();

        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Eerste'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Eerste')
            ->assertJsonPath('data.done', false)
            ->assertJsonPath('data.done_at', null)
            ->assertJsonPath('data.position', 0)
            ->assertJsonPath('data.github_issue_number', null);
        $this->task($project, 'Tweede');

        $data = $this->getJson("/api/projects/{$project->id}/tasks")->assertOk()
            ->assertJsonPath('data.0.title', 'Eerste')
            ->assertJsonPath('data.1.title', 'Tweede')
            ->assertJsonPath('data.1.position', 1)
            ->json('data.0');
        $this->assertIsArray($data);
        $this->assertSame(['id', 'section_id', 'title', 'description', 'status', 'done', 'done_at', 'position', 'github_issue_number', 'report_id', 'pr_number', 'pr_url', 'comment_count', 'archived_at', 'created_at', 'updated_at'], array_keys($data));
    }

    public function test_progress_follows_tasks_and_falls_back_to_the_manual_value(): void
    {
        $project = $this->project();
        $project->progress = 40;
        $project->save();
        $this->owner();

        $this->getJson("/api/projects/{$project->id}")->assertOk()
            ->assertJsonPath('data.progress', 40)
            ->assertJsonPath('data.progress_from_tasks', false)
            ->assertJsonPath('data.tasks_total', 0);

        $first = $this->task($project);
        $this->task($project);
        $this->task($project);
        $this->patchJson("/api/projects/{$project->id}/tasks/{$first}", ['done' => true])->assertOk()->assertJsonPath('data.done', true);

        $this->getJson("/api/projects/{$project->id}")->assertOk()
            ->assertJsonPath('data.progress', 33)
            ->assertJsonPath('data.progress_from_tasks', true)
            ->assertJsonPath('data.tasks_done', 1)
            ->assertJsonPath('data.tasks_total', 3);
        $this->getJson('/api/projects')->assertOk()
            ->assertJsonPath('data.0.tasks_done', 1)
            ->assertJsonPath('data.0.tasks_total', 3);
    }

    public function test_project_list_counts_tasks_without_n_plus_one(): void
    {
        $this->owner();
        foreach (range(1, 3) as $_) {
            $project = $this->project();
            $this->task($project);
        }

        DB::enableQueryLog();
        $this->getJson('/api/projects')->assertOk()->assertJsonCount(3, 'data');
        $selects = array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains((string) $q['query'], 'project_tasks'));
        $this->assertCount(1, $selects, 'Task counts must come from one query.');
    }

    public function test_done_keeps_its_time_and_can_be_undone(): void
    {
        $project = $this->project();
        $this->owner();
        $task = $this->task($project);

        $doneAt = $this->patchJson("/api/projects/{$project->id}/tasks/{$task}", ['done' => true])->json('data.done_at');
        $this->assertIsString($doneAt);
        $this->travel(1)->hours();
        $this->patchJson("/api/projects/{$project->id}/tasks/{$task}", ['done' => true])->assertJsonPath('data.done_at', $doneAt);
        $this->patchJson("/api/projects/{$project->id}/tasks/{$task}", ['done' => false])->assertJsonPath('data.done_at', null);
    }

    public function test_update_title_and_position(): void
    {
        $project = $this->project();
        $this->owner();
        $task = $this->task($project, 'Oud');

        $this->patchJson("/api/projects/{$project->id}/tasks/{$task}", ['title' => 'Nieuw', 'position' => 7])->assertOk()
            ->assertJsonPath('data.title', 'Nieuw')
            ->assertJsonPath('data.position', 7)
            ->assertJsonPath('data.done', false);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidUpdates(): iterable
    {
        yield 'title empty' => [['title' => ''], 'title'];
        yield 'title too long' => [['title' => str_repeat('x', 501)], 'title'];
        yield 'done not a boolean' => [['done' => 'ja'], 'done'];
        yield 'done null' => [['done' => null], 'done'];
        yield 'position negative' => [['position' => -1], 'position'];
        yield 'position null' => [['position' => null], 'position'];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidUpdates')]
    public function test_invalid_update_is_422(array $input, string $field): void
    {
        $project = $this->project();
        $this->owner();
        $task = $this->task($project);

        $this->patchJson("/api/projects/{$project->id}/tasks/{$task}", $input)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_invalid_create_is_422(): void
    {
        $project = $this->project();
        $this->owner();

        $this->postJson("/api/projects/{$project->id}/tasks", [])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => '   '])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => str_repeat('x', 501)])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->assertSame(0, Task::query()->count());
    }

    public function test_create_stops_at_the_limit(): void
    {
        $project = $this->project();
        $now = now();
        $rows = array_map(fn (int $i): array => [
            'id' => (string) Str::uuid(), 'project_id' => $project->id, 'title' => "Taak {$i}", 'position' => $i,
            'created_at' => $now, 'updated_at' => $now,
        ], range(1, Task::MAX_PER_PROJECT));
        Task::query()->insert($rows);

        $this->owner()->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Eén te veel'])
            ->assertUnprocessable()->assertJsonValidationErrors('title');
    }

    public function test_delete_removes_the_task(): void
    {
        $project = $this->project();
        $this->owner();
        $task = $this->task($project);

        $this->deleteJson("/api/projects/{$project->id}/tasks/{$task}")->assertNoContent();
        $entry = AuditEntry::query()->where('event', 'task.deleted')->sole();
        $this->assertNotNull($entry->user_id);
        $this->assertSame($project->id, $entry->context['project_id'] ?? null);
        $this->deleteJson("/api/projects/{$project->id}/tasks/{$task}")->assertNotFound();
        $this->assertSame(0, Task::query()->count());
    }

    public function test_a_task_is_only_reachable_through_its_own_project(): void
    {
        $mine = $this->project();
        $other = $this->project();
        $this->owner();
        $task = $this->task($mine);

        $this->patchJson("/api/projects/{$other->id}/tasks/{$task}", ['done' => true])->assertNotFound();
        $this->deleteJson("/api/projects/{$other->id}/tasks/{$task}")->assertNotFound();
        $this->getJson("/api/projects/{$other->id}/tasks")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_unknown_or_malformed_ids_are_404(): void
    {
        $project = $this->project();
        $this->owner();
        $unknown = (string) Str::uuid();

        $this->getJson("/api/projects/{$unknown}/tasks")->assertNotFound();
        $this->postJson("/api/projects/{$unknown}/tasks", ['title' => 'x'])->assertNotFound();
        $this->patchJson("/api/projects/{$project->id}/tasks/{$unknown}", ['done' => true])->assertNotFound();
        $this->getJson('/api/projects/not-a-uuid/tasks')->assertNotFound();
        $this->patchJson("/api/projects/{$project->id}/tasks/not-a-uuid", ['done' => true])->assertNotFound();
    }

    public function test_tasks_disappear_with_their_project(): void
    {
        $project = $this->project();
        $this->owner();
        $this->task($project);

        // Projects are archived in the app; the cascade only matters for maintenance in the database.
        Project::query()->whereKey($project->id)->delete();
        $this->assertSame(0, Task::query()->count());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routes(): iterable
    {
        $p = '00000000-0000-4000-8000-000000000000';
        $t = '00000000-0000-4000-8000-000000000001';
        yield 'index' => ['GET', "/api/projects/{$p}/tasks"];
        yield 'store' => ['POST', "/api/projects/{$p}/tasks"];
        yield 'update' => ['PATCH', "/api/projects/{$p}/tasks/{$t}"];
        yield 'destroy' => ['DELETE', "/api/projects/{$p}/tasks/{$t}"];
    }

    #[DataProvider('routes')]
    public function test_guest_gets_401(string $method, string $uri): void
    {
        $this->json($method, $uri)->assertUnauthorized();
    }

    #[DataProvider('routes')]
    public function test_owner_without_2fa_gets_403(string $method, string $uri): void
    {
        $this->actingAs(User::factory()->create())->json($method, $uri)->assertForbidden()->assertJsonPath('code', 'two_factor_required');
    }
}
