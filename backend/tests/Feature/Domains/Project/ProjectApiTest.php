<?php

namespace Tests\Feature\Domains\Project;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectPriority;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProjectApiTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): self
    {
        return $this->actingAs(User::factory()->withTwoFactor()->create());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function project(array $attributes = []): Project
    {
        $project = Project::query()->create($attributes + ['name' => 'Project '.Str::random(6)]);

        return Project::findForApi($project->id);
    }

    public function test_create_returns_201_with_code_and_defaults(): void
    {
        $first = $this->owner()->postJson('/api/projects', ['name' => 'Dashboard bouwen'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Dashboard bouwen')
            ->assertJsonPath('data.status', 'planned')
            ->assertJsonPath('data.priority', 'normal')
            ->assertJsonPath('data.progress', 0)
            ->assertJsonPath('data.archived_at', null);

        $second = $this->postJson('/api/projects', ['name' => 'Tweede', 'status' => 'active', 'priority' => 'high', 'progress' => 40])
            ->assertCreated()
            ->assertJsonPath('data.status', 'active');

        // Identity sequences are not rolled back between tests, so only the format and the order are fixed.
        $this->assertConsecutiveCodes('PRJ', $first->json('data.code'), $second->json('data.code'));
    }

    private function assertConsecutiveCodes(string $prefix, mixed $first, mixed $second): void
    {
        $this->assertIsString($first);
        $this->assertIsString($second);
        $this->assertMatchesRegularExpression("/^{$prefix}-\\d{4,}$/", $first);
        $this->assertMatchesRegularExpression("/^{$prefix}-\\d{4,}$/", $second);
        $this->assertSame((int) substr($first, 4) + 1, (int) substr($second, 4));
    }

    public function test_response_contains_only_the_chosen_fields(): void
    {
        $project = $this->project();

        $data = $this->owner()->getJson("/api/projects/{$project->id}")->assertOk()->json('data');
        $this->assertIsArray($data);
        $this->assertSame(
            ['id', 'code', 'name', 'description', 'status', 'status_auto', 'claude_may_approve', 'priority', 'progress', 'manual_progress', 'progress_from_tasks', 'tasks_done', 'tasks_doing', 'tasks_total', 'github_repo', 'github_synced_at', 'github_sync_attempted_at', 'github_sync_error', 'tags', 'archived_at', 'created_at', 'updated_at'],
            array_keys($data),
        );
        $this->assertIsString($data['created_at']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $data['created_at']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): iterable
    {
        yield 'name missing' => [[], 'name'];
        yield 'name too long' => [['name' => str_repeat('x', 201)], 'name'];
        yield 'name not a string' => [['name' => ['x']], 'name'];
        yield 'unknown status' => [['name' => 'x', 'status' => 'busy'], 'status'];
        yield 'unknown priority' => [['name' => 'x', 'priority' => 'urgent'], 'priority'];
        yield 'progress above 100' => [['name' => 'x', 'progress' => 101], 'progress'];
        yield 'progress negative' => [['name' => 'x', 'progress' => -1], 'progress'];
        yield 'description too long' => [['name' => 'x', 'description' => str_repeat('x', 10001)], 'description'];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_422(array $input, string $field): void
    {
        $this->owner()->postJson('/api/projects', $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame(0, Project::query()->count());
    }

    public function test_update_changes_only_the_sent_fields(): void
    {
        $project = $this->project(['name' => 'Oud', 'description' => 'Blijft']);

        $this->owner()->patchJson("/api/projects/{$project->id}", ['name' => 'Nieuw', 'progress' => 75])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nieuw')
            ->assertJsonPath('data.description', 'Blijft')
            ->assertJsonPath('data.progress', 75);

        $this->patchJson("/api/projects/{$project->id}", ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson("/api/projects/{$project->id}", ['description' => null])->assertOk()->assertJsonPath('data.description', null);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidPartialUpdates(): iterable
    {
        yield 'status null' => [['status' => null], 'status'];
        yield 'unknown priority' => [['priority' => 'urgent'], 'priority'];
        yield 'progress above 100' => [['progress' => 101], 'progress'];
        yield 'progress null' => [['progress' => null], 'progress'];
    }

    /**
     * A partial update must not let null or invalid values reach NOT NULL / CHECK columns (that would be a 500).
     *
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidPartialUpdates')]
    public function test_invalid_partial_update_is_422(array $input, string $field): void
    {
        $project = $this->project();
        $this->owner()->patchJson("/api/projects/{$project->id}", $input)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_priority_ranks_are_unique_and_high_comes_first(): void
    {
        $ranks = array_map(fn (ProjectPriority $p): int => $p->rank(), ProjectPriority::cases());
        sort($ranks);
        $this->assertSame(range(0, count(ProjectPriority::cases()) - 1), $ranks);
        $this->assertSame(0, ProjectPriority::High->rank());
    }

    public function test_archive_and_restore(): void
    {
        $project = $this->project();
        $this->owner();

        $archivedAt = $this->postJson("/api/projects/{$project->id}/archive")->assertOk()->json('data.archived_at');
        $this->assertIsString($archivedAt);
        $this->travel(1)->hours();
        $this->postJson("/api/projects/{$project->id}/archive")->assertOk()->assertJsonPath('data.archived_at', $archivedAt);

        $this->getJson('/api/projects')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/projects?archived=1')->assertOk()->assertJsonCount(1, 'data');

        $this->deleteJson("/api/projects/{$project->id}/archive")->assertOk()->assertJsonPath('data.archived_at', null);
        $this->getJson('/api/projects')->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(1, Project::query()->count());
    }

    public function test_list_orders_by_priority_then_recency_and_filters_by_status(): void
    {
        $low = $this->project(['name' => 'Laag', 'priority' => 'low']);
        $this->travel(1)->minutes();
        $high = $this->project(['name' => 'Hoog', 'priority' => 'high', 'status' => 'active']);
        $this->travel(1)->minutes();
        $normal = $this->project(['name' => 'Normaal']);

        $this->owner()->getJson('/api/projects')->assertOk()
            ->assertJsonPath('data.0.id', $high->id)
            ->assertJsonPath('data.1.id', $normal->id)
            ->assertJsonPath('data.2.id', $low->id);

        $this->getJson('/api/projects?status=active')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $high->id);
        $this->getJson('/api/projects?status=busy')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/projects?archived=maybe')->assertUnprocessable()->assertJsonValidationErrors('archived');
        $this->getJson('/api/projects?archived=true')->assertUnprocessable()->assertJsonValidationErrors('archived');
        $this->getJson('/api/projects?archived=0')->assertOk();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routes(): iterable
    {
        $id = '00000000-0000-4000-8000-000000000000';
        yield 'index' => ['GET', '/api/projects'];
        yield 'store' => ['POST', '/api/projects'];
        yield 'show' => ['GET', "/api/projects/{$id}"];
        yield 'update' => ['PATCH', "/api/projects/{$id}"];
        yield 'archive' => ['POST', "/api/projects/{$id}/archive"];
        yield 'restore' => ['DELETE', "/api/projects/{$id}/archive"];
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

    public function test_unknown_or_malformed_id_is_404(): void
    {
        $this->owner();
        $unknown = (string) Str::uuid();

        $this->getJson("/api/projects/{$unknown}")->assertNotFound();
        $this->patchJson("/api/projects/{$unknown}", ['name' => 'x'])->assertNotFound();
        $this->postJson("/api/projects/{$unknown}/archive")->assertNotFound();
        $this->deleteJson("/api/projects/{$unknown}/archive")->assertNotFound();
        $this->getJson('/api/projects/PRJ-0001')->assertNotFound();
        $this->getJson('/api/projects/not-a-uuid')->assertNotFound();
    }

    public function test_reads_and_writes_have_separate_rate_limits(): void
    {
        $this->owner();
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/projects')->assertOk();
        }

        $this->postJson('/api/projects', ['name' => 'Na 60 keer lezen'])->assertCreated();
    }
}
