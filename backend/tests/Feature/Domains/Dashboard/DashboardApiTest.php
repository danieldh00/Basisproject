<?php

namespace Tests\Feature\Domains\Dashboard;

use App\Domains\Idea\Idea;
use App\Domains\Project\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): self
    {
        return $this->actingAs(User::factory()->withTwoFactor()->create());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function project(string $name, array $attributes = []): Project
    {
        return Project::query()->create($attributes + ['name' => $name]);
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized();
    }

    public function test_owner_without_2fa_gets_403(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'two_factor_required');
    }

    public function test_empty_dashboard_has_every_status_at_zero(): void
    {
        $this->owner()->getJson('/api/dashboard')
            ->assertOk()
            ->assertExactJson(['data' => [
                'project_counts' => ['planned' => 0, 'active' => 0, 'on_hold' => 0, 'done' => 0],
                'active_projects' => [],
                'recent_ideas' => [],
            ]]);
    }

    public function test_counts_per_status_leave_archived_projects_out(): void
    {
        $this->project('A', ['status' => 'active']);
        $this->project('B', ['status' => 'active']);
        $this->project('C', ['status' => 'done']);
        $this->project('D', ['status' => 'on_hold']);
        $archived = $this->project('E', ['status' => 'active']);
        $archived->forceFill(['archived_at' => now()])->save();

        $this->owner()->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.project_counts', ['planned' => 0, 'active' => 2, 'on_hold' => 1, 'done' => 1]);

        $names = $this->getJson('/api/dashboard')->json('data.active_projects.*.name');
        $this->assertIsArray($names);
        sort($names);
        $this->assertSame(['A', 'B'], $names);
    }

    public function test_recent_ideas_are_the_newest_open_ones(): void
    {
        foreach (['Oud', 'Midden', 'Nieuw'] as $i => $title) {
            Idea::query()->create(['title' => $title])->forceFill(['created_at' => now()->subDays(3 - $i)])->save();
        }
        Idea::query()->create(['title' => 'Gearchiveerd'])->forceFill(['archived_at' => now()])->save();
        $converted = Idea::query()->create(['title' => 'Omgezet']);
        $this->owner()->postJson("/api/ideas/{$converted->id}/convert")->assertCreated();

        $response = $this->getJson('/api/dashboard')->assertOk();

        $this->assertSame(['Nieuw', 'Midden', 'Oud'], $response->json('data.recent_ideas.*.title'));
        $first = $response->json('data.recent_ideas.0');
        $this->assertIsArray($first);
        $this->assertSame(
            ['id', 'code', 'title', 'description', 'status', 'project', 'tags', 'converted_at', 'archived_at', 'created_at', 'updated_at'],
            array_keys($first),
        );
    }

    public function test_recent_ideas_are_capped_at_five(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            Idea::query()->create(['title' => "Idee {$i}"]);
        }

        $this->owner()->getJson('/api/dashboard')->assertOk()->assertJsonCount(5, 'data.recent_ideas');
    }

    public function test_active_projects_in_board_order_with_the_project_fields_only(): void
    {
        $this->project('Gepland', ['status' => 'planned']);
        $this->project('Normaal', ['status' => 'active']);
        $this->project('Laag', ['status' => 'active', 'priority' => 'low']);
        $this->project('Hoog', ['status' => 'active', 'priority' => 'high']);

        $response = $this->owner()->getJson('/api/dashboard')->assertOk();

        $this->assertSame(['Hoog', 'Normaal', 'Laag'], $response->json('data.active_projects.*.name'));
        $first = $response->json('data.active_projects.0');
        $this->assertIsArray($first);
        $this->assertSame(
            ['id', 'code', 'name', 'description', 'status', 'status_auto', 'priority', 'progress', 'manual_progress', 'progress_from_tasks', 'tasks_done', 'tasks_doing', 'tasks_total', 'github_repo', 'github_synced_at', 'github_sync_attempted_at', 'github_sync_error', 'tags', 'archived_at', 'created_at', 'updated_at'],
            array_keys($first),
        );
    }

    public function test_active_projects_are_capped(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->project("Actief {$i}", ['status' => 'active']);
        }

        $this->owner()->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonCount(8, 'data.active_projects')
            ->assertJsonPath('data.project_counts.active', 10);
    }

    public function test_uses_a_fixed_number_of_queries_without_select_star(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->project("Actief {$i}", ['status' => 'active']);
            Idea::query()->create(['title' => "Idee {$i}"]);
        }
        $this->owner();

        DB::enableQueryLog();
        $this->getJson('/api/dashboard')->assertOk();
        $queries = array_column(DB::getQueryLog(), 'query');

        $projectQueries = array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, '"projects"')));
        $this->assertCount(2, $projectQueries, implode("\n", $projectQueries));
        $ideaQueries = array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, '"ideas"')));
        $this->assertCount(1, $ideaQueries, implode("\n", $ideaQueries));
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('select *', strtolower($sql));
        }
    }
}
