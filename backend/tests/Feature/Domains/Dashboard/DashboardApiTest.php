<?php

namespace Tests\Feature\Domains\Dashboard;

use App\Domains\ExternalSource\ExternalSource;
use App\Domains\Idea\Idea;
use App\Domains\Lists\ListItem;
use App\Domains\Lists\TodoList;
use App\Domains\Project\Project;
use App\Domains\Recipe\Recipe;
use App\Domains\Report\Report;
use App\Domains\Wine\Wine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $owner = User::factory()->withTwoFactor()->create();
        $this->actingAs($owner);

        return $owner;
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

    public function test_member_gets_403(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create(['role' => 'member']))->getJson('/api/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'owner_only');
    }

    public function test_empty_dashboard_has_every_figure_at_zero(): void
    {
        $this->owner();

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertExactJson(['data' => [
                'lists' => ['lists' => 0, 'open_items' => 0],
                'tasks' => ['open' => 0, 'waiting' => 0],
                'recipes' => 0,
                'bottles' => 0,
                'active_projects' => 0,
                'open_ideas' => 0,
                'sources' => 0,
            ]]);
    }

    public function test_counts_only_what_is_open_or_active(): void
    {
        $owner = $this->owner();

        $list = TodoList::query()->create(['owner_id' => $owner->id, 'name' => 'Boodschappen', 'position' => 1]);
        foreach (['Melk' => 'open', 'Eieren' => 'open', 'Brood' => 'done'] as $name => $status) {
            ListItem::query()->create(['list_id' => $list->id, 'name' => $name, 'note' => '', 'status' => $status, 'position' => 1000]);
        }

        $project = Project::query()->create(['name' => 'A', 'status' => 'active']);
        Project::query()->create(['name' => 'B', 'status' => 'done']);
        Project::query()->create(['name' => 'C', 'status' => 'active'])->forceFill(['archived_at' => now()])->save();
        foreach (['accepted', 'question', 'done'] as $position => $status) {
            Report::query()->forceCreate(['project_id' => $project->id, 'reporter_id' => $owner->id, 'title' => $status, 'status' => $status, 'version' => $status === 'done' ? '1.0.0' : null, 'position' => $position]);
        }

        Idea::query()->create(['title' => 'Open']);
        Idea::query()->create(['title' => 'Gearchiveerd'])->forceFill(['archived_at' => now()])->save();
        $converted = Idea::query()->create(['title' => 'Omgezet']);
        $this->postJson("/api/ideas/{$converted->id}/convert")->assertCreated();

        Recipe::query()->create(['appliance' => 'le_creuset', 'title' => 'Ossobuco', 'scale_by' => 'servings', 'scale_amount' => 4]);
        Wine::query()->create(['name' => 'Barolo', 'kind' => 'red', 'bottles' => 3]);
        Wine::query()->create(['name' => 'Chablis', 'kind' => 'white', 'bottles' => 2]);
        // Recipes and wines are private per account (ADR 0069): someone else's do not count.
        $other = User::factory()->create(['role' => 'recipes']);
        Wine::query()->create(['user_id' => $other->id, 'name' => 'Rioja', 'kind' => 'red', 'bottles' => 9]);

        ExternalSource::query()->create(['name' => 'Bron', 'base_url' => 'https://bron.example', 'enabled' => false]);

        $data = $this->getJson('/api/dashboard')->assertOk()->json('data');
        $this->assertSame([
            'lists' => ['lists' => 1, 'open_items' => 2],
            'tasks' => ['open' => 2, 'waiting' => 1],
            'recipes' => 1,
            'bottles' => 5,
            'active_projects' => 1,
            'open_ideas' => 1,
            'sources' => 1,
        ], $data);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_data(): void
    {
        $owner = $this->owner();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/dashboard')->assertOk();
            $queries = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();
            foreach ($queries as $sql) {
                $this->assertStringNotContainsString('select *', strtolower($sql));
            }

            return count(array_filter($queries, static fn (string $sql): bool => preg_match('/from "(lists|list_items|projects|project_tasks|ideas|recipes|wines|external_sources)"/', $sql) === 1));
        };
        $empty = $count();
        for ($i = 1; $i <= 5; $i++) {
            TodoList::query()->create(['owner_id' => $owner->id, 'name' => "Lijst {$i}", 'position' => $i]);
            Project::query()->create(['name' => "Actief {$i}", 'status' => 'active']);
            Idea::query()->create(['title' => "Idee {$i}"]);
        }

        $this->assertSame($empty, $count());
    }
}
