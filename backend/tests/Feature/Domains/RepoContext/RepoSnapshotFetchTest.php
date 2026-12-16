<?php

namespace Tests\Feature\Domains\RepoContext;

use App\Domains\Github\GithubSyncError;
use App\Domains\Project\FetchGithubActivityJob;
use App\Domains\Project\GithubActivityFetch;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectGithubActivity;
use App\Domains\RepoContext\ProjectRepoSnapshot;
use App\Domains\RepoContext\RefreshRepoSnapshotJob;
use App\Domains\RepoContext\RepoSnapshotFetch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The repository snapshot per project (ADR 0052): fetched by the queue, GitHub is faked.
 */
final class RepoSnapshotFetchTest extends TestCase
{
    use RefreshDatabase;

    private const string API = 'https://api.github.com/repos/daniel/dashboard';

    private const string TREE = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const string COMMIT = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.github.token' => 'test-token', 'services.github.api_url' => 'https://api.github.com']);
        Http::preventStrayRequests();
    }

    /** @var array<string, array{0: array<string, mixed>, 1: int}> URL pattern => [body, status], first match wins */
    private array $routes = [];

    /**
     * Sets what the fake GitHub answers. Registered once per test; later calls only replace the routes.
     *
     * @param  array<string, array{0: array<string, mixed>, 1: int}>  $routes
     */
    private function fake(array $routes): void
    {
        if ($this->routes === []) {
            Http::fake(function (Request $request) {
                foreach ($this->routes as $pattern => [$body, $status]) {
                    if (Str::is($pattern, $request->url())) {
                        return Http::response($body, $status);
                    }
                }

                return Http::response(['message' => 'not faked: '.$request->url()], 500);
            });
        }
        $this->routes = $routes;
    }

    private function project(?string $repo = 'daniel/dashboard'): Project
    {
        Queue::fake();
        $project = Project::query()->create(['name' => 'Dashboard', 'github_repo' => $repo]);

        return Project::findForApi($project->id);
    }

    /**
     * @param  array<string, array{0: array<string, mixed>, 1: int}>  $overrides  URL pattern => [body, status], checked first
     */
    private function fakeGithub(array $overrides = [], string $tree = self::TREE): void
    {
        $blob = static fn (string $path): array => ['type' => 'blob', 'path' => $path];
        $file = static fn (string $text): array => [['encoding' => 'base64', 'content' => base64_encode($text), 'size' => strlen($text)], 200];
        $this->fake($overrides + [
            self::API => [['default_branch' => 'master'], 200],
            self::API.'/git/trees/master*' => [['sha' => $tree, 'truncated' => false, 'tree' => [
                $blob('README.md'), $blob('docs/FEATURES.md'), $blob('docs/STAND.md'), $blob('docs/adr/0001-first-choice.md'),
                $blob('app/Domains/Mail/Send.php'), $blob('app/Domains/Mail/Log.php'), $blob('vendor/x/y.php'), $blob('.env'),
                ['type' => 'tree', 'path' => 'app'],
            ]], 200],
            self::API.'/git/ref/heads/master' => [['object' => ['sha' => self::COMMIT]], 200],
            self::API.'/contents/README.md*' => $file("# Dashboard\n"),
            self::API.'/contents/docs/FEATURES.md*' => $file("- Mail: sends reports\n"),
            self::API.'/contents/docs/STAND.md*' => $file('token ghp_'.str_repeat('a', 36)),
        ]);
    }

    public function test_it_stores_tree_modules_docs_and_adrs_without_secrets(): void
    {
        $project = $this->project();
        $this->fakeGithub();

        $this->assertNull(app(RepoSnapshotFetch::class)->fetch($project));

        $snapshot = ProjectRepoSnapshot::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame('master', $snapshot->default_branch);
        $this->assertSame(self::TREE, $snapshot->tree_sha);
        $this->assertSame(self::COMMIT, $snapshot->commit_sha);
        $this->assertSame("README.md\napp/Domains/Mail/Log.php\napp/Domains/Mail/Send.php\ndocs/FEATURES.md\ndocs/STAND.md\ndocs/adr/0001-first-choice.md", $snapshot->paths);
        $this->assertContains(['path' => 'app/Domains/Mail', 'files' => 2], $snapshot->modules ?? []);
        // STAND.md holds a token pattern: left out. The others are kept in reading order.
        $this->assertSame(['docs/FEATURES.md', 'README.md'], array_column($snapshot->docs ?? [], 'path'));
        $this->assertSame('first choice', $snapshot->adrs[0]['title'] ?? null);
        $this->assertNull($snapshot->error);
        $this->assertNotNull($snapshot->fetched_at);
    }

    public function test_with_feature_files_only_those_are_read(): void
    {
        $project = $this->project();
        $blob = static fn (string $path): array => ['type' => 'blob', 'path' => $path];
        $file = static fn (string $text): array => [['encoding' => 'base64', 'content' => base64_encode($text), 'size' => strlen($text)], 200];
        $this->fakeGithub([
            self::API.'/git/trees/master*' => [['sha' => self::TREE, 'tree' => [$blob('README.md'), $blob('docs/features/README.md'), $blob('docs/features/mail.md'), $blob('docs/features/export.md')]], 200],
            self::API.'/contents/docs/features/mail.md*' => $file("# Mail\n\nSends mail.\n"),
            self::API.'/contents/docs/features/export.md*' => $file("# Export\n\nExports to Excel.\n"),
        ]);

        $this->assertNull(app(RepoSnapshotFetch::class)->fetch($project));

        $snapshot = ProjectRepoSnapshot::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame(['docs/features/export.md', 'docs/features/mail.md'], array_column($snapshot->docs ?? [], 'path'));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/contents/README.md'));
    }

    public function test_a_cut_off_snapshot_says_why(): void
    {
        $project = $this->project();
        $this->fakeGithub();
        $this->fake([self::API.'/git/trees/master*' => [['sha' => self::TREE, 'truncated' => true, 'tree' => [['type' => 'blob', 'path' => 'README.md']]], 200]] + $this->routes);

        app(RepoSnapshotFetch::class)->fetch($project);

        $snapshot = ProjectRepoSnapshot::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertTrue($snapshot->truncated);
        $this->assertSame('tree', $snapshot->truncated_reason);
    }

    public function test_more_feature_files_than_the_limit_are_cut_off_and_reported(): void
    {
        $project = $this->project();
        $paths = array_map(static fn (int $number): array => ['type' => 'blob', 'path' => sprintf('docs/features/f%04d.md', $number)], range(1, 501));
        $text = "# Feature\n\nDoes something.\n";
        $this->fakeGithub([
            self::API.'/git/trees/master*' => [['sha' => self::TREE, 'tree' => $paths], 200],
            self::API.'/contents/docs/features/*' => [['encoding' => 'base64', 'content' => base64_encode($text), 'size' => strlen($text)], 200],
        ]);

        app(RepoSnapshotFetch::class)->fetch($project);

        $snapshot = ProjectRepoSnapshot::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame(500, $snapshot->feature_count);
        $this->assertTrue($snapshot->truncated);
        $this->assertSame('features', $snapshot->truncated_reason);
    }

    public function test_a_complete_snapshot_is_not_marked_truncated(): void
    {
        $project = $this->project();
        $this->fakeGithub();

        app(RepoSnapshotFetch::class)->fetch($project);

        $snapshot = ProjectRepoSnapshot::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertFalse($snapshot->truncated);
        $this->assertNull($snapshot->truncated_reason);
        $this->assertSame(0, $snapshot->feature_count);
    }

    public function test_the_project_panel_endpoint_reports_the_snapshot_without_its_documents(): void
    {
        $project = $this->project();
        $this->fakeGithub();
        app(RepoSnapshotFetch::class)->fetch($project);
        $activity = new ProjectGithubActivity(['project_id' => $project->id, 'github_repo' => 'daniel/dashboard']);
        $activity->forceFill(['unavailable' => [], 'fetched_at' => now(), 'attempted_at' => now()])->save();
        $this->actingAs(User::factory()->withTwoFactor()->create());

        $this->getJson("/api/projects/{$project->id}/activity")->assertOk()
            ->assertJsonPath('data.repo_snapshot.feature_count', 0)
            ->assertJsonPath('data.repo_snapshot.truncated', false)
            ->assertJsonPath('data.repo_snapshot.error', null)
            ->assertJsonMissingPath('data.repo_snapshot.docs');

        ProjectRepoSnapshot::query()->delete();
        $this->getJson("/api/projects/{$project->id}/activity")->assertOk()->assertJsonPath('data.repo_snapshot', null);
    }

    public function test_an_unchanged_tree_reads_no_files_again(): void
    {
        $project = $this->project();
        $this->fakeGithub();
        app(RepoSnapshotFetch::class)->fetch($project);

        $before = Http::recorded()->count();
        $this->fake([self::API => [['default_branch' => 'master'], 200], self::API.'/git/trees/master*' => [['sha' => self::TREE, 'tree' => []], 200]]);
        $this->assertNull(app(RepoSnapshotFetch::class)->fetch($project));

        // Only the repository and the tree were asked; the documents stay as they were.
        $this->assertSame($before + 2, Http::recorded()->count());
        $this->assertSame(1, ProjectRepoSnapshot::query()->count());
        $this->assertCount(2, ProjectRepoSnapshot::query()->firstOrFail()->docs ?? []);
    }

    public function test_a_failure_keeps_the_previous_data_and_stores_the_error(): void
    {
        Log::spy();
        $project = $this->project();
        $this->fakeGithub();
        app(RepoSnapshotFetch::class)->fetch($project);

        $this->fake([self::API => [['default_branch' => 'master'], 200], self::API.'/git/trees/master*' => [['message' => 'boom'], 500]]);
        $this->assertSame(GithubSyncError::Unreachable, app(RepoSnapshotFetch::class)->fetch($project));

        $snapshot = ProjectRepoSnapshot::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame(GithubSyncError::Unreachable, $snapshot->error);
        $this->assertSame(self::TREE, $snapshot->tree_sha);
        $this->assertNotNull($snapshot->paths);
    }

    public function test_an_empty_repository_is_reported_as_not_found(): void
    {
        $project = $this->project();
        $this->fakeGithub([self::API.'/git/trees/master*' => [['message' => 'Git Repository is empty.'], 409]]);

        $this->assertSame(GithubSyncError::NotFound, app(RepoSnapshotFetch::class)->fetch($project));
    }

    public function test_a_project_without_a_repository_is_skipped(): void
    {
        $project = $this->project(null);

        $this->assertNull(app(RepoSnapshotFetch::class)->fetch($project));
        $this->assertSame(0, ProjectRepoSnapshot::query()->count());
    }

    public function test_a_changed_repository_link_drops_the_old_data(): void
    {
        $project = $this->project();
        $this->fakeGithub();
        app(RepoSnapshotFetch::class)->fetch($project);

        Project::query()->whereKey($project->id)->update(['github_repo' => 'daniel/other']);
        $moved = Project::findForApi($project->id);
        $this->fake(['https://api.github.com/repos/daniel/other' => [['message' => 'Not Found'], 404]]);
        $this->assertSame(GithubSyncError::NotFound, app(RepoSnapshotFetch::class)->fetch($moved));

        $snapshot = ProjectRepoSnapshot::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame('daniel/other', $snapshot->github_repo);
        $this->assertNull($snapshot->tree_sha);
        $this->assertNull($snapshot->paths);
    }

    public function test_the_activity_job_queues_a_snapshot_after_a_successful_fetch(): void
    {
        $project = $this->project();
        $this->fakeGithub([
            self::API.'/commits*' => [[], 200],
            self::API.'/pulls*' => [[], 200],
            self::API.'/actions/runs*' => [['workflow_runs' => []], 200],
            self::API.'/releases/latest' => [['message' => 'Not Found'], 404],
        ]);

        (new FetchGithubActivityJob($project->id))->handle(app(GithubActivityFetch::class));

        Queue::assertPushed(RefreshRepoSnapshotJob::class, fn (RefreshRepoSnapshotJob $job): bool => $job->projectId === $project->id);
    }

    public function test_the_activity_job_queues_no_snapshot_after_a_failed_fetch(): void
    {
        $project = $this->project();
        config(['services.github.token' => '']);

        (new FetchGithubActivityJob($project->id))->handle(app(GithubActivityFetch::class));

        Queue::assertNotPushed(RefreshRepoSnapshotJob::class);
    }
}
