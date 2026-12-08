<?php

namespace Tests\Feature\Domains\Idea;

use App\Domains\Idea\Idea;
use App\Domains\Project\Project;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class IdeaApiTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): self
    {
        return $this->actingAs(User::factory()->withTwoFactor()->create());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function idea(array $attributes = []): Idea
    {
        $idea = Idea::query()->create($attributes + ['title' => 'Idee '.Str::random(6)]);

        return Idea::findForApi($idea->id);
    }

    public function test_create_returns_201_with_code_and_defaults(): void
    {
        $first = $this->owner()->postJson('/api/ideas', ['title' => 'Podcast beginnen'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Podcast beginnen')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.status', 'new')
            ->assertJsonPath('data.project', null)
            ->assertJsonPath('data.converted_at', null)
            ->assertJsonPath('data.archived_at', null);

        $second = $this->postJson('/api/ideas', ['title' => 'Tweede', 'status' => 'exploring', 'description' => 'Uitleg'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'exploring');

        // Identity sequences are not rolled back between tests, so only the format and the order are fixed.
        $firstCode = $first->json('data.code');
        $secondCode = $second->json('data.code');
        $this->assertIsString($firstCode);
        $this->assertIsString($secondCode);
        $this->assertMatchesRegularExpression('/^IDE-\d{4,}$/', $firstCode);
        $this->assertSame((int) substr($firstCode, 4) + 1, (int) substr($secondCode, 4));
    }

    public function test_response_contains_only_the_chosen_fields(): void
    {
        $idea = $this->idea();

        $data = $this->owner()->getJson("/api/ideas/{$idea->id}")->assertOk()->json('data');
        $this->assertIsArray($data);
        $this->assertSame(
            ['id', 'code', 'title', 'description', 'status', 'project', 'tags', 'converted_at', 'archived_at', 'created_at', 'updated_at'],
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
        yield 'title missing' => [[], 'title'];
        yield 'title too long' => [['title' => str_repeat('x', 201)], 'title'];
        yield 'title not a string' => [['title' => ['x']], 'title'];
        yield 'unknown status' => [['title' => 'x', 'status' => 'busy'], 'status'];
        yield 'converted is not settable' => [['title' => 'x', 'status' => 'converted'], 'status'];
        yield 'description too long' => [['title' => 'x', 'description' => str_repeat('x', 10001)], 'description'];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_422(array $input, string $field): void
    {
        $this->owner()->postJson('/api/ideas', $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame(0, Idea::query()->count());
    }

    public function test_update_changes_only_the_sent_fields(): void
    {
        $idea = $this->idea(['title' => 'Oud', 'description' => 'Blijft']);

        $this->owner()->patchJson("/api/ideas/{$idea->id}", ['title' => 'Nieuw', 'status' => 'parked'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Nieuw')
            ->assertJsonPath('data.description', 'Blijft')
            ->assertJsonPath('data.status', 'parked');

        $this->patchJson("/api/ideas/{$idea->id}", ['title' => ''])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->patchJson("/api/ideas/{$idea->id}", ['status' => null])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson("/api/ideas/{$idea->id}", ['status' => 'converted'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson("/api/ideas/{$idea->id}", ['description' => null])->assertOk()->assertJsonPath('data.description', null);
    }

    public function test_convert_creates_a_linked_project(): void
    {
        $idea = $this->idea(['title' => 'Webshop', 'description' => 'Verkoop van prints', 'status' => 'exploring']);

        $response = $this->owner()->postJson("/api/ideas/{$idea->id}/convert")
            ->assertCreated()
            ->assertJsonPath('data.status', 'converted')
            ->assertJsonPath('data.project.name', 'Webshop');
        $this->assertIsString($response->json('data.converted_at'));

        $projectId = $response->json('data.project.id');
        $this->assertIsString($projectId);
        $project = Project::findForApi($projectId);
        $this->assertSame('Verkoop van prints', $project->description);
        $response->assertJsonPath('data.project.code', $project->code);
        $this->assertSame('planned', $project->status->value);
        $this->getJson('/api/projects')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_convert_carries_the_tags_of_the_idea_to_the_project(): void
    {
        $idea = $this->idea(['title' => 'Boodschappen']);
        $this->owner()->patchJson("/api/ideas/{$idea->id}", ['tags' => ['thuis', 'ooit']])->assertOk();

        $response = $this->postJson("/api/ideas/{$idea->id}/convert")->assertCreated();

        $projectId = $response->json('data.project.id');
        $this->assertIsString($projectId);
        $this->getJson("/api/projects/{$projectId}")->assertOk()
            ->assertJsonPath('data.tags.0.name', 'ooit')
            ->assertJsonPath('data.tags.1.name', 'thuis');
    }

    public function test_convert_twice_or_archived_is_409_and_creates_nothing(): void
    {
        $idea = $this->idea();
        $this->owner()->postJson("/api/ideas/{$idea->id}/convert")->assertCreated();
        $this->postJson("/api/ideas/{$idea->id}/convert")->assertStatus(409)->assertJsonPath('code', 'already_converted');

        $archived = $this->idea();
        $this->postJson("/api/ideas/{$archived->id}/archive")->assertOk();
        $this->postJson("/api/ideas/{$archived->id}/convert")->assertStatus(409)->assertJsonPath('code', 'archived');

        $this->assertSame(1, Project::query()->count());
    }

    public function test_converted_idea_keeps_its_status_but_title_can_change(): void
    {
        $idea = $this->idea();
        $this->owner()->postJson("/api/ideas/{$idea->id}/convert")->assertCreated();

        $this->patchJson("/api/ideas/{$idea->id}", ['status' => 'new'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson("/api/ideas/{$idea->id}", ['title' => 'Andere titel'])->assertOk()
            ->assertJsonPath('data.title', 'Andere titel')
            ->assertJsonPath('data.status', 'converted');
    }

    public function test_database_refuses_half_converted_rows(): void
    {
        $idea = $this->idea();

        $this->expectException(QueryException::class);
        DB::table('ideas')->where('id', $idea->id)->update(['status' => 'converted']);
    }

    public function test_archive_and_restore(): void
    {
        $idea = $this->idea();
        $this->owner();

        $archivedAt = $this->postJson("/api/ideas/{$idea->id}/archive")->assertOk()->json('data.archived_at');
        $this->assertIsString($archivedAt);
        $this->travel(1)->hours();
        $this->postJson("/api/ideas/{$idea->id}/archive")->assertOk()->assertJsonPath('data.archived_at', $archivedAt);

        $this->getJson('/api/ideas')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/ideas?archived=1')->assertOk()->assertJsonCount(1, 'data');

        $this->deleteJson("/api/ideas/{$idea->id}/archive")->assertOk()->assertJsonPath('data.archived_at', null);
        $this->getJson('/api/ideas')->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(1, Idea::query()->count());
    }

    public function test_list_is_newest_first_filters_by_status_and_loads_projects_in_one_query(): void
    {
        $old = $this->idea(['title' => 'Oud']);
        $this->travel(1)->minutes();
        $parked = $this->idea(['title' => 'Geparkeerd', 'status' => 'parked']);
        $this->travel(1)->minutes();
        $new = $this->idea(['title' => 'Nieuw']);
        $this->owner()->postJson("/api/ideas/{$old->id}/convert")->assertCreated();

        $projectCode = Project::query()->sole(['id', 'number'])->code;

        DB::enableQueryLog();
        $this->getJson('/api/ideas')->assertOk()
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.1.id', $parked->id)
            ->assertJsonPath('data.2.id', $old->id)
            ->assertJsonPath('data.2.project.code', $projectCode);
        $ideaQueries = array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains((string) $q['query'], '"ideas"') || str_contains((string) $q['query'], '"projects"'));
        $this->assertCount(2, $ideaQueries, 'ideas + one eager load of projects');

        $this->getJson('/api/ideas?status=parked')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $parked->id);
        $this->getJson('/api/ideas?status=busy')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/ideas?archived=true')->assertUnprocessable()->assertJsonValidationErrors('archived');
        $this->getJson('/api/ideas?archived=0')->assertOk();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routes(): iterable
    {
        $id = '00000000-0000-4000-8000-000000000000';
        yield 'index' => ['GET', '/api/ideas'];
        yield 'store' => ['POST', '/api/ideas'];
        yield 'show' => ['GET', "/api/ideas/{$id}"];
        yield 'update' => ['PATCH', "/api/ideas/{$id}"];
        yield 'archive' => ['POST', "/api/ideas/{$id}/archive"];
        yield 'restore' => ['DELETE', "/api/ideas/{$id}/archive"];
        yield 'convert' => ['POST', "/api/ideas/{$id}/convert"];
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

        $this->getJson("/api/ideas/{$unknown}")->assertNotFound();
        $this->patchJson("/api/ideas/{$unknown}", ['title' => 'x'])->assertNotFound();
        $this->postJson("/api/ideas/{$unknown}/archive")->assertNotFound();
        $this->deleteJson("/api/ideas/{$unknown}/archive")->assertNotFound();
        $this->postJson("/api/ideas/{$unknown}/convert")->assertNotFound();
        $this->getJson('/api/ideas/IDE-0001')->assertNotFound();
    }

    public function test_reads_and_writes_have_separate_rate_limits(): void
    {
        $this->owner();
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/ideas')->assertOk();
        }

        $this->postJson('/api/ideas', ['title' => 'Na 60 keer lezen'])->assertCreated();
    }
}
