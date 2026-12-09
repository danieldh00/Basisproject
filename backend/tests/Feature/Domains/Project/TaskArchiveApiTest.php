<?php

namespace Tests\Feature\Domains\Project;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * Finished tasks leave the board (ADR 0039): by hand, all at once, or a day after they were done; and back again.
 */
final class TaskArchiveApiTest extends TestCase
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

    private function task(Project $project, bool $done, string $title = 'Taak'): string
    {
        $id = $this->postJson("/api/projects/{$project->id}/tasks", ['title' => $title])->assertCreated()->json('data.id');
        $this->assertIsString($id);
        if ($done) {
            $this->patchJson("/api/projects/{$project->id}/tasks/{$id}", ['done' => true])->assertOk();
        }

        return $id;
    }

    /**
     * @return list<string>
     */
    private function boardIds(Project $project): array
    {
        /** @var list<string> $ids */
        $ids = $this->getJson("/api/projects/{$project->id}/tasks")->assertOk()->json('data.*.id');

        return $ids;
    }

    public function test_a_done_task_is_archived_and_put_back(): void
    {
        $project = $this->project();
        $this->owner();
        $id = $this->task($project, true);
        $base = "/api/projects/{$project->id}/tasks";

        $this->postJson("{$base}/{$id}/archive")->assertOk()->assertJsonPath('data.done', true);
        $this->assertNotContains($id, $this->boardIds($project));
        $this->getJson("{$base}/archive")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);

        $this->deleteJson("{$base}/{$id}/archive")->assertOk()->assertJsonPath('data.archived_at', null)->assertJsonPath('data.done', true);
        $this->assertContains($id, $this->boardIds($project));
        $this->getJson("{$base}/archive")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_an_open_task_cannot_be_archived_and_reopening_brings_a_task_back(): void
    {
        $project = $this->project();
        $this->owner();
        $base = "/api/projects/{$project->id}/tasks";
        $open = $this->task($project, false);
        $this->postJson("{$base}/{$open}/archive")->assertUnprocessable()->assertJsonValidationErrors('task');

        $done = $this->task($project, true);
        $this->postJson("{$base}/{$done}/archive")->assertOk();
        $this->patchJson("{$base}/{$done}", ['status' => 'doing'])->assertOk()->assertJsonPath('data.archived_at', null);
        $this->assertContains($done, $this->boardIds($project));
    }

    public function test_archive_all_done_takes_only_done_tasks_of_this_project(): void
    {
        $project = $this->project();
        $other = $this->project();
        $this->owner();
        $open = $this->task($project, false);
        $this->task($project, true);
        $this->task($project, true);
        $elsewhere = $this->task($other, true);

        $this->postJson("/api/projects/{$project->id}/tasks/archive-done")->assertOk()->assertJsonPath('data.archived', 2);
        $this->assertSame([$open], $this->boardIds($project));
        $this->assertSame([$elsewhere], $this->boardIds($other));
        // Archived tasks still count in the project's progress.
        $this->getJson("/api/projects/{$project->id}")->assertOk()->assertJsonPath('data.tasks_done', 2)->assertJsonPath('data.tasks_total', 3);
    }

    public function test_the_hourly_job_archives_tasks_done_for_more_than_a_day(): void
    {
        $project = $this->project();
        $this->owner();
        $old = $this->task($project, true, 'Oud');
        $fresh = $this->task($project, true, 'Vers');
        $open = $this->task($project, false, 'Open');
        $restored = $this->task($project, true, 'Teruggezet');
        DB::table('project_tasks')->whereIn('id', [$old, $restored])->update(['done_at' => now()->subHours(30), 'updated_at' => now()->subHours(30)]);
        DB::table('project_tasks')->where('id', $open)->update(['updated_at' => now()->subHours(30)]);
        // Put back from the archive just now: stays another day.
        DB::table('project_tasks')->where('id', $restored)->update(['updated_at' => now()]);

        $command = $this->artisan('tasks:archive-done');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertSuccessful()->run();

        $this->assertEqualsCanonicalizing([$fresh, $open, $restored], $this->boardIds($project));
        $this->assertNotNull(DB::table('project_tasks')->where('id', $old)->value('archived_at'));
    }

    public function test_the_archive_does_not_count_towards_the_task_limit(): void
    {
        $project = $this->project();
        $this->owner();
        $rows = [];
        for ($i = 0; $i < 500; $i++) {
            $rows[] = ['id' => (string) Str::uuid(), 'project_id' => $project->id, 'title' => "Taak {$i}", 'position' => $i, 'done_at' => now(), 'archived_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('project_tasks')->insert($rows);

        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Nieuw'])->assertCreated();
    }

    public function test_a_full_board_refuses_putting_a_task_back(): void
    {
        $project = $this->project();
        $this->owner();
        $archived = (string) Str::uuid();
        $rows = [['id' => $archived, 'project_id' => $project->id, 'title' => 'Archief', 'position' => 0, 'done_at' => now(), 'archived_at' => now(), 'created_at' => now(), 'updated_at' => now()]];
        for ($i = 1; $i <= 500; $i++) {
            $rows[] = ['id' => (string) Str::uuid(), 'project_id' => $project->id, 'title' => "Taak {$i}", 'position' => $i, 'done_at' => null, 'archived_at' => null, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('project_tasks')->insert($rows);

        $this->deleteJson("/api/projects/{$project->id}/tasks/{$archived}/archive")->assertUnprocessable()->assertJsonValidationErrors('task');
        $this->assertNotNull(DB::table('project_tasks')->where('id', $archived)->value('archived_at'));
    }

    public function test_members_cannot_archive_and_other_projects_are_not_found(): void
    {
        $project = $this->project();
        $other = $this->project();
        $this->owner();
        $id = $this->task($project, true);
        $this->postJson("/api/projects/{$other->id}/tasks/{$id}/archive")->assertNotFound();

        $member = User::factory()->member()->withTwoFactor()->create();
        app(ProjectMembers::class)->sync($member->id, [$project->id]);
        $this->actingAs($member);
        $base = "/api/projects/{$project->id}/tasks";
        $this->postJson("{$base}/{$id}/archive")->assertForbidden();
        $this->postJson("{$base}/archive-done")->assertForbidden();
        $this->getJson("{$base}/archive")->assertForbidden();
        $this->deleteJson("{$base}/{$id}/archive")->assertForbidden();
    }

    public function test_guests_get_401(): void
    {
        $project = $this->project();
        $this->getJson("/api/projects/{$project->id}/tasks/archive")->assertUnauthorized();
    }
}
