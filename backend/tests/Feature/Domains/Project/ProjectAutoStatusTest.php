<?php

namespace Tests\Feature\Domains\Project;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectAutoStatus;
use App\Domains\Project\ProjectGithubActivity;
use App\Domains\Project\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProjectAutoStatusTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = CarbonImmutable::parse('2026-12-19 10:00:00', 'UTC');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function project(string $status, array $attributes = [], int $quietDays = 30): Project
    {
        $project = Project::query()->create($attributes + ['name' => 'P '.$status, 'status' => $status]);
        DB::table('projects')->where('id', $project->id)->update(['updated_at' => $this->now->subDays($quietDays)]);

        return $project;
    }

    private function statusOf(Project $project): string
    {
        $status = DB::table('projects')->where('id', $project->id)->value('status');
        $this->assertIsString($status);

        return $status;
    }

    private function applyAuto(): int
    {
        return (new ProjectAutoStatus)->apply($this->now);
    }

    public function test_planned_project_with_a_recent_task_becomes_active(): void
    {
        $project = $this->project('planned');
        $task = new Task(['title' => 'Bouwen']);
        $task->project_id = $project->id;
        $task->save();
        DB::table('project_tasks')->where('id', $task->id)->update(['updated_at' => $this->now->subDays(2)]);

        $this->assertSame(1, $this->applyAuto());
        $this->assertSame('active', $this->statusOf($project));
    }

    public function test_recent_commit_makes_a_paused_project_active(): void
    {
        $project = $this->project('on_hold', ['github_repo' => 'daniel/app']);
        ProjectGithubActivity::query()->create(['project_id' => $project->id, 'github_repo' => 'daniel/app']);
        DB::table('project_github_activity')->where('project_id', $project->id)
            ->update(['commits' => json_encode([['sha' => 'abc', 'message' => 'x', 'at' => $this->now->subDays(3)->toIso8601ZuluString()]])]);

        $this->applyAuto();
        $this->assertSame('active', $this->statusOf($project));
    }

    public function test_quiet_active_project_is_paused(): void
    {
        $project = $this->project('active');

        $this->applyAuto();
        $this->assertSame('on_hold', $this->statusOf($project));
    }

    public function test_active_project_with_recent_edit_stays_active_and_planned_without_activity_stays_planned(): void
    {
        $busy = $this->project('active', [], 3);
        $idle = $this->project('planned');

        $this->assertSame(0, $this->applyAuto());
        $this->assertSame('active', $this->statusOf($busy));
        $this->assertSame('planned', $this->statusOf($idle));
    }

    public function test_manual_done_and_archived_projects_are_left_alone(): void
    {
        $manual = $this->project('active', ['status_auto' => false]);
        $done = $this->project('done');
        $archived = $this->project('active');
        DB::table('projects')->where('id', $archived->id)->update(['archived_at' => $this->now]);

        $this->assertSame(0, $this->applyAuto());
        $this->assertSame('active', $this->statusOf($manual));
        $this->assertSame('done', $this->statusOf($done));
        $this->assertSame('active', $this->statusOf($archived));
    }

    public function test_status_set_by_hand_switches_automatic_off_and_can_be_switched_on_again(): void
    {
        $project = $this->project('planned');
        $this->actingAs(User::factory()->withTwoFactor()->create());

        $this->patchJson("/api/projects/{$project->id}", ['status' => 'on_hold'])
            ->assertOk()->assertJsonPath('data.status_auto', false);
        $this->patchJson("/api/projects/{$project->id}", ['status_auto' => true])
            ->assertOk()->assertJsonPath('data.status_auto', true)->assertJsonPath('data.status', 'on_hold');
        $this->postJson('/api/projects', ['name' => 'Nieuw'])->assertCreated()->assertJsonPath('data.status_auto', true);
        $this->postJson('/api/projects', ['name' => 'Met status', 'status' => 'active'])->assertCreated()->assertJsonPath('data.status_auto', false);
    }
}
