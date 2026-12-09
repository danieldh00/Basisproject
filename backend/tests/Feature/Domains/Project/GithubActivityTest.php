<?php

namespace Tests\Feature\Domains\Project;

use App\Domains\Github\GithubSyncError;
use App\Domains\Project\FetchGithubActivityJob;
use App\Domains\Project\GithubActivityFetch;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectGithubActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * GitHub activity per project (ADR 0022): commits, open pull requests, CI state and the live version, fetched by the
 * queue and read by the API. GitHub is faked.
 */
final class GithubActivityTest extends TestCase
{
    use RefreshDatabase;

    private const string API = 'https://api.github.com/repos/daniel/dashboard';

    private const string SHA_NEW = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const string SHA_OLD = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.github.token' => 'test-token', 'services.github.api_url' => 'https://api.github.com']);
        Http::preventStrayRequests();
    }

    private function project(?string $repo = 'daniel/dashboard'): Project
    {
        Queue::fake();
        $project = Project::query()->create(['name' => 'Dashboard', 'github_repo' => $repo]);

        return Project::findForApi($project->id);
    }

    /**
     * @return array<string, mixed>
     */
    private static function workflowRun(string $sha, string $status, ?string $conclusion, int $id): array
    {
        return ['head_sha' => $sha, 'status' => $status, 'conclusion' => $conclusion, 'html_url' => "https://github.com/daniel/dashboard/actions/runs/{$id}", 'updated_at' => '2026-12-07T10:0'.$id.':00Z'];
    }

    /** @var array<string, array{0: mixed, 1: int}|callable(): array{0: mixed, 1: int}> URL pattern => [body, status], first match wins */
    private array $routes = [];

    /**
     * Sets what the fake GitHub answers. Registered once per test; later calls only replace the routes.
     *
     * @param  list<array<string, mixed>>  $runs
     * @param  array<string, array{0: mixed, 1: int}|callable(): array{0: mixed, 1: int}>  $overrides  checked before the defaults
     */
    private function fakeGithub(array $runs = [], array $overrides = []): void
    {
        $first = $this->routes === [];
        $this->routes = $overrides + [
            self::API.'/commits*' => [[
                ['sha' => self::SHA_NEW, 'html_url' => 'https://github.com/daniel/dashboard/commit/'.self::SHA_NEW,
                    'commit' => ['message' => "Startscherm bouwen\n\nMet details", 'committer' => ['date' => '2026-12-07T09:00:00Z'], 'author' => ['name' => 'Daniël']],
                    'author' => ['login' => 'daniel']],
                ['sha' => self::SHA_OLD, 'html_url' => 'https://github.com/daniel/dashboard/commit/'.self::SHA_OLD,
                    'commit' => ['message' => '', 'committer' => ['date' => '2026-12-06T09:00:00Z'], 'author' => ['name' => 'Iemand']],
                    'author' => null],
            ], 200],
            self::API.'/pulls*' => [[
                ['number' => 12, 'title' => 'Activiteit tonen', 'draft' => true, 'user' => ['login' => 'daniel'], 'updated_at' => '2026-12-07T11:00:00Z', 'html_url' => 'https://github.com/daniel/dashboard/pull/12'],
            ], 200],
            self::API.'/actions/runs*' => [['total_count' => count($runs), 'workflow_runs' => $runs], 200],
            self::API.'/releases/latest' => [['tag_name' => 'v0.3.0', 'html_url' => 'https://github.com/daniel/dashboard/releases/tag/v0.3.0', 'published_at' => '2026-12-05T12:00:00Z'], 200],
            self::API.'/compare/*' => [['ahead_by' => 4], 200],
            // Without a release the version comes from a manifest file; by default the repository has none.
            self::API.'/git/trees/*' => [['sha' => self::SHA_NEW, 'tree' => [], 'truncated' => false], 200],
            self::API => [['default_branch' => 'master'], 200],
        ];
        if (! $first) {
            return;
        }
        Http::fake(function (Request $request) {
            foreach ($this->routes as $pattern => $route) {
                if (Str::is($pattern, $request->url())) {
                    [$body, $status] = is_callable($route) ? $route() : $route;

                    return Http::response(is_array($body) ? $body : [], $status);
                }
            }

            return null;
        });
    }

    private function fetch(Project $project): ?GithubSyncError
    {
        return app(GithubActivityFetch::class)->fetch($project);
    }

    public function test_everything_is_read_and_stored(): void
    {
        $this->fakeGithub([self::workflowRun(self::SHA_NEW, 'completed', 'success', 1), self::workflowRun(self::SHA_NEW, 'completed', 'skipped', 2), self::workflowRun(self::SHA_OLD, 'completed', 'failure', 3)]);
        $project = $this->project();

        $this->assertNull($this->fetch($project));

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertSame('master', $activity->default_branch);
        $this->assertSame('success', $activity->ci_state, 'only the runs of the newest commit count');
        $this->assertSame(1, $activity->open_pulls);
        $this->assertSame('v0.3.0', $activity->release_tag);
        $this->assertSame(4, $activity->commits_since_release);
        $this->assertSame([], $activity->unavailable);
        $this->assertNotNull($activity->commits);
        $this->assertSame('Startscherm bouwen', $activity->commits[0]['message']);
        $this->assertSame('daniel', $activity->commits[0]['author']);
        $this->assertSame('Iemand', $activity->commits[1]['author']);
        $this->assertSame('(geen omschrijving)', $activity->commits[1]['message']);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/commits?sha=master') && $request->hasHeader('Authorization', 'Bearer test-token'));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/compare/v0.3.0...master'));
    }

    public function test_without_a_release_the_version_comes_from_a_manifest_file(): void
    {
        $manifest = static fn (string $text): array => [['encoding' => 'base64', 'size' => strlen($text), 'content' => chunk_split(base64_encode($text), 60, "\n")], 200];
        $this->fakeGithub([], [
            self::API.'/releases/latest' => [['message' => 'Not Found'], 404],
            self::API.'/git/trees/*' => [['tree' => [
                ['path' => 'package.json', 'type' => 'blob'],
                ['path' => '.circleci/config.yml', 'type' => 'blob'],
                ['path' => 'hub/backend/package.json', 'type' => 'blob'],
                ['path' => 'hub/backend/node_modules/x/package.json', 'type' => 'blob'],
                ['path' => 'hub/frontend/tests/config.yaml', 'type' => 'blob'],
                ['path' => 'app/config.yaml', 'type' => 'blob'],
            ], 'truncated' => false], 200],
            // The add-on manifest goes first, but this one has no version: the next candidate is read.
            self::API.'/contents/app/config.yaml*' => $manifest("name: Dashboard\nslug: dashboard\n"),
            self::API.'/contents/package.json*' => $manifest('{"name": "root", "version": "0.0.0"}'),
            self::API.'/contents/hub/backend/package.json*' => $manifest('{"name": "hub", "version": "1.54.5"}'),
            self::API.'/commits?sha=master&path=*' => [[
                ['sha' => self::SHA_OLD, 'commit' => ['committer' => ['date' => '2026-12-08T20:00:00Z']]],
            ], 200],
            self::API.'/compare/'.self::SHA_OLD.'...master*' => [['ahead_by' => 2], 200],
        ]);
        $project = $this->project();

        $this->assertNull($this->fetch($project));

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertSame('1.54.5', $activity->release_tag, '0.0.0 is a placeholder, files under node_modules and tests are skipped');
        $this->assertSame('https://github.com/daniel/dashboard/blob/master/hub/backend/package.json', $activity->release_url);
        $this->assertSame('2026-12-08T20:00:00+00:00', $activity->release_at?->toIso8601String());
        $this->assertSame(2, $activity->commits_since_release);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'node_modules') || str_contains($request->url(), 'circleci'));
    }

    public function test_a_repository_without_release_or_manifest_has_no_version(): void
    {
        $this->fakeGithub([], [self::API.'/releases/latest' => [['message' => 'Not Found'], 404]]);
        $project = $this->project();

        $this->assertNull($this->fetch($project));

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertNull($activity->release_tag);
        $this->assertNull($activity->commits_since_release);
        $this->assertSame([], $activity->unavailable);
    }

    public function test_a_failing_manifest_read_gives_no_version_instead_of_a_failed_run(): void
    {
        $this->fakeGithub([], [
            self::API.'/releases/latest' => [['message' => 'Not Found'], 404],
            self::API.'/git/trees/*' => [['message' => 'Server Error'], 502],
        ]);
        $project = $this->project();

        $this->assertNull($this->fetch($project));
        $this->assertNull(ProjectGithubActivity::query()->sole()->release_tag);

        // An empty repository has no tree (409): simply no version.
        $this->fakeGithub([], [
            self::API.'/releases/latest' => [['message' => 'Not Found'], 404],
            self::API.'/git/trees/*' => [['message' => 'Git Repository is empty.'], 409],
        ]);
        $this->assertNull($this->fetch($project));
        $this->assertNull(ProjectGithubActivity::query()->sole()->release_tag);
    }

    public function test_a_failing_commit_lookup_keeps_the_version_found(): void
    {
        $this->fakeGithub([], [
            self::API.'/releases/latest' => [['message' => 'Not Found'], 404],
            self::API.'/git/trees/*' => [['tree' => [['path' => 'package.json', 'type' => 'blob']], 'truncated' => false], 200],
            self::API.'/contents/package.json*' => [['encoding' => 'base64', 'size' => 30, 'content' => base64_encode('{"version": "2.1.0"}')], 200],
            self::API.'/commits?sha=master&path=*' => [['message' => 'Server Error'], 502],
        ]);
        $project = $this->project();

        $this->assertNull($this->fetch($project));

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertSame('2.1.0', $activity->release_tag);
        $this->assertNull($activity->release_at);
        $this->assertNull($activity->commits_since_release);
    }

    public function test_ci_state_failure_beats_pending_and_points_at_the_failed_run(): void
    {
        $this->fakeGithub([self::workflowRun(self::SHA_NEW, 'in_progress', null, 1), self::workflowRun(self::SHA_NEW, 'completed', 'failure', 2)]);
        $this->fetch($this->project());
        $activity = ProjectGithubActivity::query()->sole();
        $this->assertSame('failure', $activity->ci_state);
        $this->assertSame('https://github.com/daniel/dashboard/actions/runs/2', $activity->ci_url);
    }

    public function test_ci_state_is_pending_while_a_run_is_busy_and_none_without_runs(): void
    {
        $this->fakeGithub([self::workflowRun(self::SHA_NEW, 'queued', null, 1), self::workflowRun(self::SHA_NEW, 'completed', 'success', 2)]);
        $project = $this->project();
        $this->fetch($project);
        $this->assertSame('pending', ProjectGithubActivity::query()->value('ci_state'));

        $this->fakeGithub();
        $this->fetch($project);
        $this->assertSame('none', ProjectGithubActivity::query()->value('ci_state'));

        $this->fakeGithub([self::workflowRun(self::SHA_NEW, 'completed', 'cancelled', 3), self::workflowRun(self::SHA_NEW, 'completed', 'success', 4)]);
        $this->fetch($project);
        $this->assertSame('success', ProjectGithubActivity::query()->value('ci_state'));

        $this->fakeGithub([self::workflowRun(self::SHA_NEW, 'completed', 'cancelled', 5), self::workflowRun(self::SHA_NEW, 'completed', 'cancelled', 6)]);
        $this->fetch($project);
        $this->assertSame('none', ProjectGithubActivity::query()->value('ci_state'));

        $forkRun = ['event' => 'pull_request'] + self::workflowRun(self::SHA_OLD, 'completed', 'failure', 3);
        $this->fakeGithub([$forkRun, self::workflowRun(self::SHA_NEW, 'completed', 'success', 2)]);
        $this->fetch($project);
        $this->assertSame('success', ProjectGithubActivity::query()->value('ci_state'));

        $this->fakeGithub([self::workflowRun(self::SHA_NEW, 'completed', 'skipped', 4), self::workflowRun(self::SHA_NEW, 'completed', 'neutral', 5)]);
        $this->fetch($project);
        $this->assertSame('none', ProjectGithubActivity::query()->value('ci_state'));

        $this->fakeGithub([self::workflowRun(self::SHA_NEW, 'completed', 'action_required', 6), self::workflowRun(self::SHA_NEW, 'completed', 'success', 7)]);
        $this->fetch($project);
        $this->assertSame('pending', ProjectGithubActivity::query()->value('ci_state'));

        $this->fakeGithub([self::workflowRun(self::SHA_NEW, 'completed', 'stale', 8), self::workflowRun(self::SHA_NEW, 'completed', 'timed_out', 9)]);
        $this->fetch($project);
        $this->assertSame('failure', ProjectGithubActivity::query()->value('ci_state'));
    }

    public function test_an_empty_repository_has_no_commits_instead_of_an_error(): void
    {
        $this->fakeGithub(overrides: [self::API.'/commits*' => [['message' => 'Git Repository is empty.'], 409]]);
        $this->assertNull($this->fetch($this->project()));
        $this->assertSame([], ProjectGithubActivity::query()->sole()->commits);
    }

    public function test_a_refused_permission_marks_only_that_part_unavailable(): void
    {
        $this->fakeGithub(overrides: [
            self::API.'/actions/runs*' => [['message' => 'Resource not accessible by integration'], 403],
            self::API.'/pulls*' => [['message' => 'Resource not accessible by integration'], 403],
        ]);
        $this->assertNull($this->fetch($this->project()));

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertSame(['pulls', 'ci'], $activity->unavailable);
        $this->assertNull($activity->ci_state);
        $this->assertNull($activity->open_pulls);
        $this->assertSame('v0.3.0', $activity->release_tag);
    }

    public function test_an_invalid_token_fails_the_run_instead_of_marking_parts_unavailable(): void
    {
        $this->fakeGithub(overrides: [self::API.'/pulls*' => [['message' => 'Bad credentials'], 401]]);
        Log::shouldReceive('warning')->once();
        $this->assertSame(GithubSyncError::Unauthorized, $this->fetch($this->project()));
        $this->assertSame([], ProjectGithubActivity::query()->sole()->unavailable);
    }

    public function test_a_secondary_rate_limit_is_not_a_missing_permission(): void
    {
        $project = $this->project();
        $this->fakeGithub();
        $this->fetch($project);

        $this->fakeGithub(overrides: [self::API.'/pulls*' => [['message' => 'You have exceeded a secondary rate limit. Please wait a few minutes before you try again.'], 403]]);
        Log::shouldReceive('warning')->once();
        $this->assertSame(GithubSyncError::RateLimited, $this->fetch($project));

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertSame([], $activity->unavailable);
        $this->assertSame(1, $activity->open_pulls);
    }

    public function test_a_refused_compare_keeps_the_release_visible(): void
    {
        $this->fakeGithub(overrides: [self::API.'/compare/*' => [['message' => 'Resource not accessible by integration'], 403]]);
        $this->assertNull($this->fetch($this->project()));

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertSame([], $activity->unavailable);
        $this->assertSame('v0.3.0', $activity->release_tag);
        $this->assertNull($activity->commits_since_release);
    }

    public function test_without_release_there_is_no_version_and_no_compare(): void
    {
        $this->fakeGithub(overrides: [self::API.'/releases/latest' => [['message' => 'Not Found'], 404]]);
        $this->fetch($this->project());

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertNull($activity->release_tag);
        $this->assertNull($activity->commits_since_release);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/compare/'));
    }

    public function test_a_failure_keeps_the_previous_data_and_is_logged(): void
    {
        $this->fakeGithub();
        $project = $this->project();
        $this->fetch($project);

        $this->fakeGithub(overrides: [self::API => [[], 500]]);
        Log::shouldReceive('warning')->once();
        $this->assertSame(GithubSyncError::Unreachable, $this->fetch($project));

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertSame(GithubSyncError::Unreachable, $activity->error);
        $this->assertSame('v0.3.0', $activity->release_tag);
        $this->assertNotNull($activity->fetched_at);
        $this->assertTrue($activity->attempted_at?->isAfter($activity->fetched_at) || $activity->attempted_at?->eq($activity->fetched_at));
    }

    public function test_a_failure_halfway_stores_nothing_of_that_run(): void
    {
        $this->fakeGithub(overrides: [self::API.'/commits*' => [['message' => 'Resource not accessible by integration'], 403]]);
        $project = $this->project();
        $this->fetch($project);
        $this->assertSame(['commits'], ProjectGithubActivity::query()->sole()->unavailable);

        // Commits are allowed now, but CI fails with a server error: the old row stays as it was.
        $this->fakeGithub(overrides: [self::API.'/actions/runs*' => [['message' => 'boom'], 500]]);
        Log::shouldReceive('warning')->once();
        $this->assertSame(GithubSyncError::Unreachable, $this->fetch($project));

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertSame(['commits'], $activity->unavailable);
        $this->assertNull($activity->commits);
        $this->assertSame(GithubSyncError::Unreachable, $activity->error);
    }

    public function test_an_invalid_answer_is_an_error_not_an_exception(): void
    {
        $this->fakeGithub(overrides: [self::API.'/commits*' => [[['sha' => 'niet-geldig']], 200]]);
        $this->assertSame(GithubSyncError::InvalidResponse, $this->fetch($this->project()));
    }

    public function test_another_repository_starts_from_scratch(): void
    {
        $this->fakeGithub();
        $project = $this->project();
        $this->fetch($project);

        $project->github_repo = 'daniel/website';
        $project->save();
        $this->fakeGithub(overrides: ['https://api.github.com/repos/daniel/website' => [[], 404]]);
        $this->assertSame(GithubSyncError::NotFound, $this->fetch(Project::findForApi($project->id)));

        $activity = ProjectGithubActivity::query()->sole();
        $this->assertSame('daniel/website', $activity->github_repo);
        $this->assertNull($activity->release_tag);
        $this->assertNull($activity->commits);
    }

    public function test_a_repository_change_during_the_fetch_writes_nothing(): void
    {
        $project = $this->project();
        $this->fakeGithub(overrides: [self::API => function () use ($project) {
            Project::query()->whereKey($project->id)->update(['github_repo' => 'daniel/website']);

            return [['default_branch' => 'master'], 200];
        }]);
        $this->fetch($project);
        $this->assertSame(0, ProjectGithubActivity::query()->count());
    }

    public function test_a_parallel_fetch_that_inserted_first_wins_without_an_exception(): void
    {
        $project = $this->project();
        $this->fakeGithub(overrides: [self::API => function () use ($project) {
            ProjectGithubActivity::query()->forceCreate(['project_id' => $project->id, 'github_repo' => 'daniel/dashboard', 'unavailable' => []]);

            return [['default_branch' => 'master'], 200];
        }]);
        $this->assertNull($this->fetch($project));
        $this->assertSame(1, ProjectGithubActivity::query()->count());
    }

    public function test_the_command_queues_a_fetch_per_active_project_with_a_repository(): void
    {
        $with = $this->project();
        $this->project(null);
        $archived = $this->project('daniel/oud');
        $archived->archived_at = now()->toImmutable();
        $archived->save();
        Queue::fake();

        $command = $this->artisan('github:activity');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutputToContain('1 ophaalactie(s) klaargezet.')->assertSuccessful()->run();

        Queue::assertPushed(FetchGithubActivityJob::class, 1);
        Queue::assertPushed(FetchGithubActivityJob::class, fn (FetchGithubActivityJob $job): bool => $job->projectId === $with->id);
    }

    public function test_the_job_skips_archived_projects(): void
    {
        $project = $this->project();
        $project->archived_at = now()->toImmutable();
        $project->save();
        $this->fakeGithub();
        (new FetchGithubActivityJob($project->id))->handle(app(GithubActivityFetch::class));
        Http::assertNothingSent();
    }

    public function test_api_lists_summaries_and_shows_the_full_activity(): void
    {
        $this->fakeGithub([self::workflowRun(self::SHA_NEW, 'completed', 'success', 1)]);
        $project = $this->project();
        $this->fetch($project);
        $empty = $this->project('daniel/leeg');
        $this->actingAs(User::factory()->withTwoFactor()->create());

        $this->getJson('/api/projects/activity')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.project_id', $project->id)
            ->assertJsonPath('data.0.ci_state', 'success')
            ->assertJsonPath('data.0.open_pulls', 1)
            ->assertJsonPath('data.0.release_tag', 'v0.3.0')
            ->assertJsonMissingPath('data.0.commits');

        $this->getJson("/api/projects/{$project->id}/activity")->assertOk()
            ->assertJsonPath('data.default_branch', 'master')
            ->assertJsonPath('data.commits.0.message', 'Startscherm bouwen')
            ->assertJsonPath('data.pulls.0.number', 12)
            ->assertJsonPath('data.pulls.0.draft', true)
            ->assertJsonPath('data.release_url', 'https://github.com/daniel/dashboard/releases/tag/v0.3.0');

        $this->getJson("/api/projects/{$empty->id}/activity")->assertOk()->assertExactJson(['data' => null]);
        $this->getJson('/api/projects/00000000-0000-4000-8000-000000000000/activity')->assertNotFound();
        $this->getJson('/api/projects/geen-uuid/activity')->assertNotFound();

        // An archived project keeps its row but leaves the board.
        Project::query()->whereKey($project->id)->update(['archived_at' => now()]);
        $this->getJson('/api/projects/activity')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_api_hides_data_of_a_previous_repository(): void
    {
        $this->fakeGithub();
        $project = $this->project();
        $this->fetch($project);
        Project::query()->whereKey($project->id)->update(['github_repo' => 'daniel/website']);
        $this->actingAs(User::factory()->withTwoFactor()->create());

        $this->getJson('/api/projects/activity')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/projects/{$project->id}/activity")->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_api_requires_login_and_2fa(): void
    {
        $project = $this->project();
        $this->getJson('/api/projects/activity')->assertUnauthorized();
        $this->getJson("/api/projects/{$project->id}/activity")->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/projects/activity')->assertForbidden();
        $this->getJson("/api/projects/{$project->id}/activity")->assertForbidden();
    }

    public function test_sync_now_also_queues_an_activity_fetch(): void
    {
        $project = $this->project();
        Queue::fake();
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $this->postJson("/api/projects/{$project->id}/github-sync")->assertStatus(202);
        Queue::assertPushed(FetchGithubActivityJob::class, fn (FetchGithubActivityJob $job): bool => $job->projectId === $project->id);
    }
}
