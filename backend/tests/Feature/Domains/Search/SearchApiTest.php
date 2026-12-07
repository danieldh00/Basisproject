<?php

namespace Tests\Feature\Domains\Search;

use App\Domains\Idea\Idea;
use App\Domains\Project\Project;
use App\Domains\Project\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SearchApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->withTwoFactor()->create());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function project(string $name, array $attributes = []): Project
    {
        $project = new Project(['name' => $name]);
        $project->forceFill($attributes)->save();

        return Project::findForApi($project->id);
    }

    private function task(Project $project, string $title, bool $done = false): void
    {
        $task = new Task(['title' => $title]);
        $task->project_id = $project->id;
        $task->position = Task::nextPosition($project->id);
        $task->done_at = $done ? now()->toImmutable() : null;
        $task->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function idea(string $title, array $attributes = []): Idea
    {
        $idea = new Idea(['title' => $title]);
        $idea->forceFill($attributes)->save();

        return Idea::findForApi($idea->id);
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function search(string $query): TestResponse
    {
        return $this->getJson('/api/search?'.$query)->assertOk();
    }

    /**
     * One field of every result of a kind.
     *
     * @param  TestResponse<JsonResponse>  $response
     * @return list<string>
     */
    private function names(TestResponse $response, string $kind, string $field): array
    {
        return $this->strings($response->json("data.{$kind}.items.*.{$field}"));
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     * @return list<string>
     */
    private function keys(TestResponse $response, string $path): array
    {
        $value = $response->json($path);
        $this->assertIsArray($value);

        return $this->strings(array_keys($value));
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $values): array
    {
        $this->assertIsArray($values);

        return array_values(array_map(fn (mixed $value): string => is_string($value) ? $value : $this->fail('not a string'), $values));
    }

    public function test_finds_projects_tasks_and_ideas_in_one_call(): void
    {
        $tool = $this->project('Looptracker', ['description' => 'Hardloop-timers voor intervallen']);
        $this->project('Boodschappen');
        $this->task($tool, 'Schema hardlopen 5 km afmaken');
        $this->task($tool, 'Iets anders');
        $this->idea('Hardloop-statistieken op het startscherm');
        $this->idea('Podcast');

        $data = $this->search('q=hardlo');
        $this->assertSame(['projects', 'tasks', 'ideas'], $this->keys($data, 'data'));
        $this->assertSame(['Looptracker'], $this->names($data, 'projects', 'name'));
        $this->assertSame(['Schema hardlopen 5 km afmaken'], $this->names($data, 'tasks', 'title'));
        $this->assertSame(['Hardloop-statistieken op het startscherm'], $this->names($data, 'ideas', 'title'));
        $data->assertJsonPath('data.projects.more', false);

        $this->assertSame(['id', 'code', 'name', 'status', 'archived', 'tags'], $this->keys($data, 'data.projects.items.0'));
        $this->assertSame(['id', 'title', 'done', 'project'], $this->keys($data, 'data.tasks.items.0'));
        $data->assertJsonPath('data.tasks.items.0.project.code', $tool->code);
        $this->assertSame(['id', 'code', 'title', 'status', 'archived', 'tags'], $this->keys($data, 'data.ideas.items.0'));

        // Description matches too; a typo still finds the word (trigram similarity).
        $this->assertSame(['Looptracker'], $this->names($this->search('q=intervallen'), 'projects', 'name'));
        $this->assertSame(['Looptracker'], $this->names($this->search('q=looptraker'), 'projects', 'name'));
    }

    public function test_code_search_and_best_match_first(): void
    {
        $exact = $this->project('Dashboard');
        $this->project('Oud dashboard van vroeger');
        $idea = $this->idea('Dashboard voor mama');

        $this->assertSame(['Dashboard', 'Oud dashboard van vroeger'], $this->names($this->search('q=dash'), 'projects', 'name'));
        $this->assertSame([$exact->code], $this->names($this->search('q='.strtolower($exact->code)), 'projects', 'code'));
        $this->assertSame([$idea->code], $this->names($this->search('q=IDE-'.$idea->number), 'ideas', 'code'));
    }

    public function test_like_wildcards_are_literal(): void
    {
        $this->project('100% klaar');
        $this->project('Tweede project');

        $this->assertSame(['100% klaar'], $this->names($this->search('q='.urlencode('0%')), 'projects', 'name'));
        $this->assertSame([], $this->names($this->search('q='.urlencode('__')), 'projects', 'name'));
    }

    public function test_archive_only_on_request_and_done_tasks_last(): void
    {
        $project = $this->project('Archief project', ['archived_at' => now()]);
        $this->task($project, 'Taak in archief');
        $this->idea('Archief idee', ['archived_at' => now()]);
        $open = $this->project('Open project');
        $this->task($open, 'Archief opruimen', true);
        $this->task($open, 'Archief bekijken');

        $data = $this->search('q=archief');
        $this->assertSame([], $this->names($data, 'projects', 'name'));
        $this->assertSame([], $this->names($data, 'ideas', 'title'));
        $this->assertSame(['Archief bekijken', 'Archief opruimen'], $this->names($data, 'tasks', 'title'));

        $all = $this->search('q=archief&archived=1');
        $this->assertSame(['Archief project'], $this->names($all, 'projects', 'name'));
        $all->assertJsonPath('data.projects.items.0.archived', true);
        $this->assertSame(['Archief idee'], $this->names($all, 'ideas', 'title'));
        $this->assertCount(3, $this->names($all, 'tasks', 'title'));
    }

    public function test_tags_filter_and_tags_without_term(): void
    {
        $tagged = $this->project('Hardlopen');
        $this->patchJson("/api/projects/{$tagged->id}", ['tags' => ['hobby']]);
        $this->task($tagged, 'Hartslag koppelen');
        $other = $this->project('Werkproject');
        $this->task($other, 'Hartslag voor werk');
        $idea = $this->idea('Hartslag-idee');
        $this->patchJson("/api/ideas/{$idea->id}", ['tags' => ['hobby']]);
        $this->idea('Ander idee');

        $data = $this->search('tags[]=hobby');
        $this->assertSame(['Hardlopen'], $this->names($data, 'projects', 'name'));
        $this->assertSame(['Hartslag koppelen'], $this->names($data, 'tasks', 'title'));
        $this->assertSame(['Hartslag-idee'], $this->names($data, 'ideas', 'title'));
        $data->assertJsonPath('data.projects.items.0.tags.0.name', 'hobby');

        $this->assertSame(['Hartslag koppelen'], $this->names($this->search('q=hartslag&tags[]=Hobby'), 'tasks', 'title'));
        // Next to tags a too short term is dropped, like the SPA and the MCP tool do.
        $this->assertSame(['Hardlopen'], $this->names($this->search('q=x&tags[]=hobby'), 'projects', 'name'));
    }

    public function test_types_and_limit(): void
    {
        foreach (range(1, 4) as $i) {
            $this->project("Project {$i}");
            $this->idea("Project-idee {$i}");
        }

        $data = $this->search('q=project&types[]=ideas&limit=3');
        $this->assertSame([], $this->names($data, 'projects', 'name'));
        $this->assertCount(3, $this->names($data, 'ideas', 'title'));
        $data->assertJsonPath('data.ideas.more', true);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidQueries(): iterable
    {
        yield 'nothing' => [''];
        yield 'one character' => ['q=a'];
        yield 'blank' => ['q=%20%20'];
        yield 'too long' => ['q='.str_repeat('x', 101)];
        yield 'unknown type' => ['q=ab&types[]=users'];
        yield 'limit too high' => ['q=ab&limit=51'];
        yield 'limit zero' => ['q=ab&limit=0'];
        yield 'archived other value' => ['q=ab&archived=yes'];
        yield 'bad tag' => ['tags[]=a%2Cb'];
        yield 'tags not a list' => ['tags=hobby'];
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_queries_are_422(string $query): void
    {
        $this->getJson('/api/search?'.$query)->assertUnprocessable();
    }

    public function test_query_count_is_bounded(): void
    {
        foreach (range(1, 5) as $i) {
            $project = $this->project("Zoek {$i}");
            $this->task($project, "Zoektaak {$i}");
            $this->idea("Zoekidee {$i}");
        }

        DB::enableQueryLog();
        $this->search('q=zoek');
        // projects + their tags, tasks + their project summaries, ideas + their tags; plus auth/session queries.
        $domainQueries = array_filter(
            DB::getQueryLog(),
            fn (array $query): bool => (bool) preg_match('/\b(projects|project_tasks|ideas|project_tag|idea_tag)\b/', $query['query']),
        );
        $this->assertLessThanOrEqual(6, count($domainQueries));
    }

    public function test_guests_get_401(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/search?q=ab')->assertUnauthorized();
    }

    public function test_owner_without_2fa_gets_403(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/search?q=ab')
            ->assertForbidden()->assertJsonPath('code', 'two_factor_required');
    }
}
