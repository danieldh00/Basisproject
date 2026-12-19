<?php

namespace Tests\Feature\Domains\Project;

use App\Domains\Project\Project;
use App\Domains\Project\Task;
use App\Domains\Project\TaskOrganizer;
use App\Domains\Project\TaskSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Sections in the task list, moving tasks and the prefix conversion (ADR 0031).
 */
final class TaskSectionApiTest extends TestCase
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

    private function section(Project $project, string $name): string
    {
        $id = $this->postJson("/api/projects/{$project->id}/task-sections", ['name' => $name])->assertCreated()->json('data.id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function task(Project $project, string $title, array $extra = []): string
    {
        $id = $this->postJson("/api/projects/{$project->id}/tasks", ['title' => $title, ...$extra])->assertCreated()->json('data.id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * Titles in list order (the order the API uses), per section id ('' = without section).
     *
     * @return array<string, list<string>>
     */
    private function lists(Project $project): array
    {
        $out = [];
        foreach (Task::query()->where('project_id', $project->id)->orderBy('position')->get(['section_id', 'title']) as $task) {
            $out[$task->section_id ?? ''][] = $task->title;
        }

        return $out;
    }

    public function test_sections_are_listed_in_order_and_names_are_unique_per_project(): void
    {
        $project = $this->project();
        $this->owner();
        $woning = $this->section($project, 'Woning');
        $this->section($project, 'Schuur');

        $this->postJson("/api/projects/{$project->id}/task-sections", ['name' => 'woning'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->getJson("/api/projects/{$project->id}/tasks")->assertOk()
            ->assertJsonPath('sections.0.name', 'Woning')
            ->assertJsonPath('sections.1.name', 'Schuur');

        $this->patchJson("/api/projects/{$project->id}/task-sections/{$woning}", ['name' => 'Huis', 'position' => 1])->assertOk()
            ->assertJsonPath('data.name', 'Huis')->assertJsonPath('data.position', 1);
        $this->getJson("/api/projects/{$project->id}/tasks")->assertJsonPath('sections.0.name', 'Schuur')->assertJsonPath('sections.1.name', 'Huis');

        // Another project may use the same name.
        $other = $this->project();
        $this->section($other, 'Huis');
    }

    public function test_new_task_goes_to_the_end_of_its_section(): void
    {
        $project = $this->project();
        $this->owner();
        $woning = $this->section($project, 'Woning');
        $this->task($project, 'W1', ['section_id' => $woning]);
        $this->task($project, 'Los');
        $this->task($project, 'W2', ['section_id' => $woning]);

        $this->assertSame([$woning => ['W1', 'W2'], '' => ['Los']], $this->lists($project));
    }

    public function test_move_within_and_between_sections(): void
    {
        $project = $this->project();
        $this->owner();
        $a = $this->section($project, 'A');
        $b = $this->section($project, 'B');
        $a1 = $this->task($project, 'a1', ['section_id' => $a]);
        $a2 = $this->task($project, 'a2', ['section_id' => $a]);
        $b1 = $this->task($project, 'b1', ['section_id' => $b]);

        $this->postJson("/api/projects/{$project->id}/tasks/{$a2}/move", ['section_id' => $a, 'before_id' => $a1])->assertOk();
        $this->assertSame([$a => ['a2', 'a1'], $b => ['b1']], $this->lists($project));

        // Dropped in front of itself: nothing moves.
        $this->postJson("/api/projects/{$project->id}/tasks/{$a2}/move", ['section_id' => $a, 'before_id' => $a2])->assertOk();
        $this->assertSame([$a => ['a2', 'a1'], $b => ['b1']], $this->lists($project));

        $this->postJson("/api/projects/{$project->id}/tasks/{$a1}/move", ['section_id' => $b, 'before_id' => $b1])->assertOk()
            ->assertJsonPath('data.section_id', $b);
        $this->assertSame([$a => ['a2'], $b => ['a1', 'b1']], $this->lists($project));

        $this->postJson("/api/projects/{$project->id}/tasks/{$a2}/move", ['section_id' => null])->assertOk()->assertJsonPath('data.section_id', null);
        $this->postJson("/api/projects/{$project->id}/tasks/{$b1}/move", ['section_id' => $b, 'before_id' => $a2])
            ->assertUnprocessable()->assertJsonValidationErrors('before_id');
    }

    public function test_removing_a_section_keeps_its_tasks(): void
    {
        $project = $this->project();
        $this->owner();
        $woning = $this->section($project, 'Woning');
        $task = $this->task($project, 'Switch', ['section_id' => $woning]);

        $this->deleteJson("/api/projects/{$project->id}/task-sections/{$woning}")->assertNoContent();
        $this->assertNull(Task::query()->findOrFail($task)->section_id);
    }

    public function test_prefixes_become_sections(): void
    {
        $project = $this->project();
        $this->owner();
        $this->section($project, 'Woning');
        foreach (['woning: switch plaatsen', 'meterkast schuur: AP plaatsen', 'Meterkast schuur: utp', 'link woning-schuur testen', '10:30 overleg', 'zie https://example.org'] as $title) {
            $this->task($project, $title);
        }

        $this->postJson("/api/projects/{$project->id}/tasks/sections-from-prefixes")->assertOk()
            ->assertJsonPath('data.tasks', 3)->assertJsonPath('data.sections', 1);

        $this->getJson("/api/projects/{$project->id}/tasks")->assertJsonPath('sections.0.name', 'Woning')->assertJsonPath('sections.1.name', 'Meterkast schuur');
        $woning = TaskSection::idByName($project->id, 'Woning');
        $meterkast = TaskSection::idByName($project->id, 'Meterkast schuur');
        $this->assertNotNull($woning);
        $this->assertNotNull($meterkast);
        $lists = $this->lists($project);
        $this->assertSame(['switch plaatsen'], $lists[$woning]);
        $this->assertSame(['AP plaatsen', 'utp'], $lists[$meterkast]);
        $this->assertSame(['link woning-schuur testen', '10:30 overleg', 'zie https://example.org'], $lists['']);

        // Running it again changes nothing.
        $this->postJson("/api/projects/{$project->id}/tasks/sections-from-prefixes")->assertOk()->assertJsonPath('data.tasks', 0);
    }

    public function test_a_report_keeps_its_title_when_prefixes_become_sections(): void
    {
        $project = $this->project();
        $this->owner();
        $id = $this->task($project, 'Login: knop werkt niet');
        $reporter = User::factory()->member()->create();
        DB::table('project_tasks')->where('id', $id)->update(['reporter_id' => $reporter->id, 'type' => 'bug', 'priority' => 'normal', 'description' => 'b']);

        $this->postJson("/api/projects/{$project->id}/tasks/sections-from-prefixes")->assertOk()->assertJsonPath('data.tasks', 0);

        $task = Task::query()->findOrFail($id);
        $this->assertSame('Login: knop werkt niet', $task->title);
        $this->assertNull($task->section_id);
    }

    public function test_split_prefix(): void
    {
        $this->assertSame(['woning', 'vezel patchen'], TaskOrganizer::splitPrefix('woning: vezel patchen'));
        $this->assertNull(TaskOrganizer::splitPrefix('https://example.org'));
        $this->assertNull(TaskOrganizer::splitPrefix('10:30 overleg'));
        $this->assertNull(TaskOrganizer::splitPrefix('Overleg om 14:30 met Piet'));
        $this->assertSame(['Fase 2', 'opleveren'], TaskOrganizer::splitPrefix('Fase 2: opleveren'));
        $this->assertNull(TaskOrganizer::splitPrefix('woning:'));
        $this->assertNull(TaskOrganizer::splitPrefix(' : alleen spaties'));
        $this->assertNull(TaskOrganizer::splitPrefix(str_repeat('x', 41).': te lang'));
    }

    public function test_github_tasks_are_not_renamed_but_can_move(): void
    {
        $project = $this->project();
        $this->owner();
        $woning = $this->section($project, 'Woning');
        $id = (string) Str::uuid();
        DB::table('project_tasks')->insert(['id' => $id, 'project_id' => $project->id, 'title' => 'woning: issue', 'position' => 0, 'github_issue_number' => 7, 'created_at' => now(), 'updated_at' => now()]);

        $this->postJson("/api/projects/{$project->id}/tasks/sections-from-prefixes")->assertOk()->assertJsonPath('data.tasks', 0);
        $this->postJson("/api/projects/{$project->id}/tasks/{$id}/move", ['section_id' => $woning])->assertOk()
            ->assertJsonPath('data.title', 'woning: issue')->assertJsonPath('data.section_id', $woning);
    }

    public function test_sections_and_tasks_are_only_reachable_through_their_own_project(): void
    {
        $project = $this->project();
        $other = $this->project();
        $this->owner();
        $foreign = $this->section($other, 'Vreemd');
        $task = $this->task($project, 'Taak');

        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'x', 'section_id' => $foreign])->assertNotFound();
        $this->postJson("/api/projects/{$project->id}/tasks/{$task}/move", ['section_id' => $foreign])->assertNotFound();
        $this->patchJson("/api/projects/{$project->id}/task-sections/{$foreign}", ['name' => 'y'])->assertNotFound();
        $this->deleteJson("/api/projects/{$project->id}/task-sections/{$foreign}")->assertNotFound();
        $this->postJson("/api/projects/{$other->id}/tasks/{$task}/move", ['section_id' => null])->assertNotFound();
    }

    public function test_invalid_input_is_422(): void
    {
        $project = $this->project();
        $this->owner();
        $task = $this->task($project, 'Taak');

        $this->postJson("/api/projects/{$project->id}/task-sections", ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson("/api/projects/{$project->id}/task-sections", ['name' => str_repeat('x', 101)])->assertUnprocessable();
        $this->postJson("/api/projects/{$project->id}/task-sections", ['name' => 'Nieuw', 'position' => 0])->assertUnprocessable()->assertJsonValidationErrors('position');
        $section = $this->section($project, 'Woning');
        $this->patchJson("/api/projects/{$project->id}/task-sections/{$section}", [])->assertUnprocessable()->assertJsonValidationErrors('position');
        $this->patchJson("/api/projects/{$project->id}/task-sections/{$section}", ['name' => '', 'position' => 1])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson("/api/projects/{$project->id}/tasks/{$task}/move", [])->assertUnprocessable()->assertJsonValidationErrors('section_id');
        $this->postJson("/api/projects/{$project->id}/tasks/{$task}/move", ['section_id' => 'geen'])->assertUnprocessable();
        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'x', 'section_id' => 'geen'])->assertUnprocessable();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routes(): iterable
    {
        $p = '00000000-0000-4000-8000-000000000000';
        $s = '00000000-0000-4000-8000-000000000001';
        yield 'section store' => ['POST', "/api/projects/{$p}/task-sections"];
        yield 'section update' => ['PATCH', "/api/projects/{$p}/task-sections/{$s}"];
        yield 'section destroy' => ['DELETE', "/api/projects/{$p}/task-sections/{$s}"];
        yield 'move' => ['POST', "/api/projects/{$p}/tasks/{$s}/move"];
        yield 'prefixes' => ['POST', "/api/projects/{$p}/tasks/sections-from-prefixes"];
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

    #[DataProvider('routes')]
    public function test_member_gets_403(string $method, string $uri): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        $this->actingAs($member)->json($method, $uri)->assertForbidden();
    }

    public function test_unknown_project_is_404(): void
    {
        $this->owner();
        $p = '00000000-0000-4000-8000-000000000000';
        $this->postJson("/api/projects/{$p}/task-sections", ['name' => 'x'])->assertNotFound();
        $this->postJson("/api/projects/{$p}/tasks/sections-from-prefixes")->assertNotFound();
    }
}
