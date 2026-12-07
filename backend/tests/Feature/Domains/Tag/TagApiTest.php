<?php

namespace Tests\Feature\Domains\Tag;

use App\Domains\Idea\Idea;
use App\Domains\Project\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TagApiTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): self
    {
        return $this->actingAs(User::factory()->withTwoFactor()->create());
    }

    private function projectId(string $name = 'Dashboard'): string
    {
        return Project::query()->create(['name' => $name])->id;
    }

    private function ideaId(string $title = 'Podcast'): string
    {
        return Idea::query()->create(['title' => $title])->id;
    }

    /**
     * @return list<string>
     */
    private function tagNames(mixed $tags): array
    {
        $this->assertIsArray($tags);

        return array_map(function (mixed $tag): string {
            $this->assertIsArray($tag);
            $this->assertSame(['id', 'name', 'color'], array_keys($tag));
            $this->assertIsString($tag['name']);

            return $tag['name'];
        }, array_values($tags));
    }

    /**
     * @return list<string>
     */
    private function column(mixed $rows, string $field): array
    {
        $this->assertIsArray($rows);
        $values = [];
        foreach ($rows as $row) {
            $this->assertIsArray($row);
            $this->assertIsString($row[$field]);
            $values[] = $row[$field];
        }

        return $values;
    }

    public function test_project_tags_are_normalized_created_and_replaced(): void
    {
        $id = $this->projectId();

        $response = $this->owner()->patchJson("/api/projects/{$id}", ['tags' => ['#Home Assistant', 'werk']])->assertOk();
        $this->assertSame(['home-assistant', 'werk'], $this->tagNames($response->json('data.tags')));
        $this->assertSame('gray', $response->json('data.tags.0.color'));

        // Replacing keeps the existing tag (same id) and removes the one left out.
        $werkId = $response->json('data.tags.1.id');
        $replaced = $this->patchJson("/api/projects/{$id}", ['tags' => ['werk', 'laravel']])->assertOk();
        $this->assertSame(['laravel', 'werk'], $this->tagNames($replaced->json('data.tags')));
        $this->assertSame($werkId, $replaced->json('data.tags.1.id'));

        // Without `tags` the tags stay; an empty list removes them all. Tags themselves are not deleted.
        $this->patchJson("/api/projects/{$id}", ['name' => 'Nieuw'])->assertJsonPath('data.tags.0.name', 'laravel');
        $this->patchJson("/api/projects/{$id}", ['tags' => []])->assertJsonPath('data.tags', []);
        $this->assertSame(3, DB::table('tags')->count());
    }

    public function test_a_change_of_tags_alone_counts_as_a_change(): void
    {
        $project = $this->projectId();
        $idea = $this->ideaId();
        $this->travel(1)->hours();

        $this->owner()->patchJson("/api/projects/{$project}", ['tags' => ['werk']])->assertOk();
        $this->patchJson("/api/ideas/{$idea}", ['tags' => ['werk']])->assertOk();
        $this->assertTrue(Project::query()->findOrFail($project)->updated_at->isSameMinute(now()));
        $this->assertTrue(Idea::query()->findOrFail($idea)->updated_at->isSameMinute(now()));

        // The same tags again change nothing.
        $this->travel(1)->hours();
        $this->patchJson("/api/projects/{$project}", ['tags' => ['werk']])->assertOk();
        $this->assertFalse(Project::query()->findOrFail($project)->updated_at->isSameMinute(now()));
    }

    public function test_create_project_and_idea_with_tags(): void
    {
        $this->owner()->postJson('/api/projects', ['name' => 'Hardlopen', 'tags' => ['hobby']])
            ->assertCreated()->assertJsonPath('data.tags.0.name', 'hobby');
        $this->postJson('/api/ideas', ['title' => 'Hartslag', 'tags' => ['hobby', 'sport']])
            ->assertCreated()->assertJsonPath('data.tags.1.name', 'sport');

        $this->assertSame(2, DB::table('tags')->count());
    }

    public function test_idea_tags_can_be_replaced(): void
    {
        $id = $this->ideaId();

        $this->owner()->patchJson("/api/ideas/{$id}", ['tags' => ['later']])->assertOk()->assertJsonPath('data.tags.0.name', 'later');
        $this->patchJson("/api/ideas/{$id}", ['tags' => []])->assertOk()->assertJsonPath('data.tags', []);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidTags(): iterable
    {
        yield 'not a list' => [['a' => 'werk']];
        yield 'not an array' => ['werk'];
        yield 'too long' => [[str_repeat('x', 31)]];
        yield 'empty name' => [['  ']];
        yield 'starts with a hyphen' => [['-werk']];
        yield 'comma' => [['werk,thuis']];
        yield 'duplicate after normalizing' => [['Werk', 'werk']];
        yield 'more than ten' => [array_map(fn (int $i): string => "tag{$i}", range(1, 11))];
        yield 'not a string' => [[['x']]];
    }

    #[DataProvider('invalidTags')]
    public function test_invalid_tags_are_rejected(mixed $tags): void
    {
        $id = $this->projectId();

        $this->owner()->patchJson("/api/projects/{$id}", ['tags' => $tags])->assertUnprocessable();
        $this->postJson('/api/ideas', ['title' => 'x', 'tags' => $tags])->assertUnprocessable();
        $this->assertSame(0, DB::table('tags')->count());
    }

    public function test_lists_filter_on_all_given_tags(): void
    {
        $both = $this->projectId('Beide');
        $one = $this->projectId('Een');
        $this->projectId('Geen');
        $this->owner()->patchJson("/api/projects/{$both}", ['tags' => ['hobby', 'sport']]);
        $this->patchJson("/api/projects/{$one}", ['tags' => ['hobby']]);

        $names = fn (string $url): array => $this->column($this->getJson($url)->assertOk()->json('data'), 'name');
        $this->assertEqualsCanonicalizing(['Beide', 'Een'], $names('/api/projects?tags[]=hobby'));
        $this->assertSame(['Beide'], $names('/api/projects?tags[]=Hobby&tags[]=sport'));
        $this->assertSame([], $names('/api/projects?tags[]=onbekend'));
        $this->getJson('/api/projects?tags=hobby')->assertUnprocessable();

        $idea = $this->ideaId('Getagd');
        $this->ideaId('Los');
        $this->patchJson("/api/ideas/{$idea}", ['tags' => ['hobby']]);
        $this->assertSame(['Getagd'], $this->column($this->getJson('/api/ideas?tags[]=hobby')->json('data'), 'title'));
    }

    public function test_list_tags_with_counts_rename_recolour_and_delete(): void
    {
        $project = $this->projectId();
        $idea = $this->ideaId();
        $this->owner()->patchJson("/api/projects/{$project}", ['tags' => ['werk', 'thuis']]);
        $this->patchJson("/api/ideas/{$idea}", ['tags' => ['werk']]);

        $list = $this->getJson('/api/tags')->assertOk();
        $this->assertSame(['thuis', 'werk'], $this->column($list->json('data'), 'name'));
        $list->assertJsonPath('data.1.project_count', 1)->assertJsonPath('data.1.idea_count', 1);
        $item = $list->json('data.1');
        $this->assertIsArray($item);
        $this->assertSame(['id', 'name', 'color', 'project_count', 'idea_count'], array_keys($item));

        $werk = $list->json('data.1.id');
        $this->assertIsString($werk);
        $this->patchJson("/api/tags/{$werk}", ['name' => 'Klantwerk', 'color' => 'blue'])
            ->assertOk()->assertJsonPath('data.name', 'klantwerk')->assertJsonPath('data.color', 'blue');
        $this->patchJson("/api/tags/{$werk}", ['name' => 'thuis'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson("/api/tags/{$werk}", ['color' => 'pink'])->assertUnprocessable()->assertJsonValidationErrors('color');
        // Renaming to its own name is fine.
        $this->patchJson("/api/tags/{$werk}", ['name' => 'klantwerk'])->assertOk();

        $this->deleteJson("/api/tags/{$werk}")->assertNoContent();
        $this->getJson("/api/projects/{$project}")->assertJsonPath('data.tags.0.name', 'thuis')->assertJsonCount(1, 'data.tags');
        $this->getJson("/api/ideas/{$idea}")->assertJsonPath('data.tags', []);
    }

    public function test_unknown_tag_is_404_and_routes_need_login(): void
    {
        $missing = (string) Str::uuid();
        $this->owner()->patchJson("/api/tags/{$missing}", ['color' => 'red'])->assertNotFound();
        $this->deleteJson("/api/tags/{$missing}")->assertNotFound();
        $this->patchJson('/api/tags/geen-uuid', ['color' => 'red'])->assertNotFound();
    }

    public function test_guests_get_401(): void
    {
        $this->getJson('/api/tags')->assertUnauthorized();
        $this->patchJson('/api/tags/'.Str::uuid(), ['color' => 'red'])->assertUnauthorized();
        $this->deleteJson('/api/tags/'.Str::uuid())->assertUnauthorized();
    }

    public function test_owner_without_2fa_gets_403(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/tags')->assertForbidden()->assertJsonPath('code', 'two_factor_required');
        $this->patchJson('/api/tags/'.Str::uuid(), ['color' => 'red'])->assertForbidden()->assertJsonPath('code', 'two_factor_required');
        $this->deleteJson('/api/tags/'.Str::uuid())->assertForbidden()->assertJsonPath('code', 'two_factor_required');
    }

    public function test_project_list_loads_tags_without_n_plus_one(): void
    {
        $this->owner();
        foreach (['A', 'B', 'C'] as $name) {
            $id = $this->projectId($name);
            $this->patchJson("/api/projects/{$id}", ['tags' => ['x', strtolower($name)]]);
        }

        DB::enableQueryLog();
        $this->getJson('/api/projects')->assertOk();
        $tagQueries = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'project_tag'));
        $this->assertCount(1, $tagQueries);
    }
}
