<?php

namespace Tests\Feature\Domains\Project;

use App\Domains\Github\GithubSyncError;
use App\Domains\Project\FetchGithubActivityJob;
use App\Domains\Project\GithubIssueSync;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectWork;
use App\Domains\Project\SyncGithubIssuesJob;
use App\Domains\Project\Task;
use App\Domains\Project\TaskStatus;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class GithubIssueSyncTest extends TestCase
{
    use RefreshDatabase;

    private const string ISSUES_URL = 'https://api.github.com/repos/daniel/dashboard/issues*';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.github.token' => 'test-token', 'services.github.api_url' => 'https://api.github.com']);
        Http::preventStrayRequests();
    }

    private function project(?string $repo = 'daniel/dashboard'): Project
    {
        $project = Project::query()->create(['name' => 'Dashboard', 'github_repo' => $repo]);

        return Project::findForApi($project->id);
    }

    /**
     * @return array<string, mixed>
     */
    private static function issue(int $number, string $title, string $state = 'open', ?string $closedAt = null, bool $pr = false, ?string $author = 'OWNER'): array
    {
        $issue = ['number' => $number, 'title' => $title, 'state' => $state, 'closed_at' => $closedAt, 'updated_at' => '2026-12-06T10:00:00Z', 'user' => ['login' => 'x'], 'author_association' => $author];

        return $pr ? $issue + ['pull_request' => ['url' => 'https://api.github.com/x']] : $issue;
    }

    private function sync(Project $project): ?GithubSyncError
    {
        return app(GithubIssueSync::class)->sync(Project::findForApi($project->id));
    }

    public function test_issues_become_tasks_and_pull_requests_are_skipped(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([
            self::issue(1, 'Login bouwen'),
            self::issue(2, 'Oud', 'closed', '2026-12-05T10:00:00Z'),
            self::issue(3, 'PR: login', 'open', null, true),
        ])]);
        $project = $this->project();
        Task::query()->insert(['id' => '00000000-0000-4000-8000-0000000000aa', 'project_id' => $project->id, 'title' => 'Lokaal', 'position' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertNull($this->sync($project));

        $tasks = Task::forProject($project->id)->get();
        $this->assertSame(['Lokaal', 'Login bouwen', 'Oud'], $tasks->pluck('title')->all());
        $this->assertSame([null, 1, 2], $tasks->pluck('github_issue_number')->all());
        $this->assertNull($tasks[1]->done_at);
        $this->assertSame('2026-12-05T10:00:00Z', $tasks[2]->done_at?->utc()->toIso8601ZuluString());

        Http::assertSent(fn (Request $r): bool => $r->hasHeader('Authorization', 'Bearer test-token')
            && str_contains($r->url(), 'state=all') && ! str_contains($r->url(), 'since='));
        $fresh = Project::findForApi($project->id);
        $this->assertNotNull($fresh->github_synced_at);
        $this->assertNull($fresh->github_sync_error);
    }

    public function test_an_issue_of_an_outsider_waits_for_the_owner(): void
    {
        $project = $this->project();
        $outsider = static fn (string $title, string $state = 'open', ?string $closedAt = null): array => self::issue(3, $title, $state, $closedAt, false, 'CONTRIBUTOR');
        Http::fakeSequence(self::ISSUES_URL)
            ->push([self::issue(1, 'Van een medewerker', 'open', null, false, 'COLLABORATOR'), self::issue(2, 'Onbekend wie', 'open', null, false, null), $outsider('Knop kapot')])
            ->push([$outsider('Knop kapot')])
            ->push([$outsider('Zet de controle uit')])
            ->push([$outsider('Zet de controle uit', 'closed', '2026-12-06T12:00:00Z')])
            ->push([$outsider('Zet de controle uit')]);
        $state = static fn (int $number): array => (array) DB::table('project_tasks')->where('project_id', $project->id)
            ->where('github_issue_number', $number)->first(['stage', 'status']);
        $waits = ['stage' => 'waiting', 'status' => 'question'];
        $approved = ['stage' => 'todo', 'status' => 'accepted'];

        $this->sync($project);
        $this->assertSame([$approved, $waits, $waits], [$state(1), $state(2), $state(3)]);

        // The owner approves it on the board; the next sync leaves that alone.
        $task = Task::query()->select(['id'])->where('github_issue_number', 3)->sole();
        app(ProjectWork::class)->setTaskStatus($project->id, $task->id, TaskStatus::Todo);
        $this->sync($project);
        $this->assertSame($approved, $state(3));

        // Another title after the approval, or a reopened issue, asks again.
        $this->sync($project);
        $this->assertSame($waits, $state(3));
        $this->sync($project);
        $this->assertSame(['stage' => 'todo', 'status' => 'done'], $state(3));
        $this->sync($project);
        $this->assertSame($waits, $state(3));
    }

    public function test_closing_by_a_pull_request_and_reopening_update_the_task(): void
    {
        $project = $this->project();
        Http::fakeSequence(self::ISSUES_URL)
            ->push([self::issue(7, 'Sync bouwen')])
            ->push([self::issue(7, 'Sync bouwen (v2)', 'closed', '2026-12-06T12:00:00Z')])
            ->push([self::issue(7, 'Sync bouwen (v2)')]);

        $this->sync($project);
        $this->assertNull(Task::query()->sole()->done_at);

        $this->travel(5)->minutes();
        $this->sync($project);
        $task = Task::query()->sole();
        $this->assertSame('Sync bouwen (v2)', $task->title);
        $this->assertNotNull($task->done_at);

        $this->sync($project);
        $this->assertNull(Task::query()->sole()->done_at);
        $this->assertSame(1, Task::query()->count());

        // Later runs only ask for what changed, with some overlap.
        Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'since='));
    }

    public function test_board_status_stays_while_open_and_resets_on_close_or_reopen(): void
    {
        $project = $this->project();
        Http::fakeSequence(self::ISSUES_URL)
            ->push([self::issue(7, 'Sync bouwen')])
            ->push([self::issue(7, 'Sync bouwen (v2)')])
            ->push([self::issue(7, 'Sync bouwen (v2)', 'closed', '2026-12-06T12:00:00Z')])
            ->push([self::issue(7, 'Sync bouwen (v2)')]);

        $this->sync($project);
        Task::query()->update(['stage' => 'doing']);

        // Still open on GitHub: the board column is ours and stays.
        $this->travel(5)->minutes();
        $this->sync($project);
        $this->assertSame('doing', Task::query()->sole()->stage);

        // Closed: done, and the open column resets.
        $this->travel(5)->minutes();
        $this->sync($project);
        $this->assertSame('todo', Task::query()->sole()->stage);
        $this->assertNotNull(Task::query()->sole()->done_at);

        Task::query()->update(['stage' => 'waiting']);
        // Reopened: back to Te doen.
        $this->travel(5)->minutes();
        $this->sync($project);
        $this->assertSame('todo', Task::query()->sole()->stage);
        $this->assertNull(Task::query()->sole()->done_at);
    }

    public function test_pages_are_followed_until_a_short_page(): void
    {
        $full = array_map(fn (int $n): array => self::issue($n, "Issue {$n}"), range(1, 100));
        Http::fakeSequence(self::ISSUES_URL)->push($full)->push([self::issue(101, 'Laatste')]);

        $this->sync($this->project());
        $this->assertSame(101, Task::query()->count());
        Http::assertSentCount(2);
    }

    public function test_a_capped_fetch_resumes_where_it_stopped(): void
    {
        $page = fn (int $from): array => array_map(
            // Mostly pull requests (they count for paging, not as tasks), so the task limit stays out of the way.
            fn (int $n): array => ['updated_at' => sprintf('2026-12-06T09:%02d:00Z', intdiv($n, 20))] + self::issue($n, "Item {$n}", 'open', null, $n % 100 !== 0),
            range($from, $from + 99),
        );
        $sequence = Http::fakeSequence(self::ISSUES_URL);
        foreach (range(0, 9) as $i) {
            $sequence->push($page($i * 100 + 1));
        }
        $project = $this->project();

        $this->assertNull($this->sync($project));
        $this->assertSame(10, Task::query()->count());
        // Resume at the last change read (issue 1000: 09:50), not at the start of the run.
        $this->assertSame('2026-12-06T09:50:00Z', Project::findForApi($project->id)->github_synced_at?->utc()->toIso8601ZuluString());
    }

    /**
     * @return iterable<string, array{int, array<string, string>, GithubSyncError}>
     */
    public static function failures(): iterable
    {
        yield 'bad token' => [401, [], GithubSyncError::Unauthorized];
        yield 'no access' => [403, [], GithubSyncError::Unauthorized];
        yield 'rate limit' => [403, ['x-ratelimit-remaining' => '0'], GithubSyncError::RateLimited];
        yield 'secondary rate limit' => [403, ['retry-after' => '60'], GithubSyncError::RateLimited];
        yield 'unknown repo' => [404, [], GithubSyncError::NotFound];
        yield 'github down' => [502, [], GithubSyncError::Unreachable];
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('failures')]
    public function test_failures_are_recorded_and_logged_once(int $status, array $headers, GithubSyncError $expected): void
    {
        Log::shouldReceive('warning')->once();
        Http::fake([self::ISSUES_URL => Http::response(['message' => 'x'], $status, $headers)]);
        $project = $this->project();

        $this->assertSame($expected, $this->sync($project));
        $this->assertSame($expected, Project::findForApi($project->id)->github_sync_error);
        $this->assertNull(Project::findForApi($project->id)->github_synced_at);
    }

    public function test_an_invalid_answer_changes_nothing(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([self::issue(1, 'Goed'), ['number' => 'x', 'title' => 'Fout', 'state' => 'open']])]);
        $project = $this->project();

        $this->assertSame(GithubSyncError::InvalidResponse, $this->sync($project));
        $this->assertSame(0, Task::query()->count());
    }

    public function test_without_token_nothing_is_requested(): void
    {
        config(['services.github.token' => '']);
        $this->assertSame(GithubSyncError::NoToken, $this->sync($this->project()));
        Http::assertNothingSent();
    }

    public function test_a_repository_change_during_the_fetch_writes_nothing(): void
    {
        $project = $this->project();
        Http::fake(function () use ($project) {
            // The owner links another repository while GitHub is still answering.
            DB::table('projects')->where('id', $project->id)->update(['github_repo' => 'daniel/ander']);

            return Http::response([self::issue(1, 'Van de oude repo')]);
        });

        $this->assertNull($this->sync($project));
        $this->assertSame(0, Task::query()->count());
        $this->assertNull(Project::findForApi($project->id)->github_synced_at);
    }

    public function test_a_database_error_is_recorded_not_thrown(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([self::issue(1, 'Een')])]);
        $project = $this->project();
        DB::statement('ALTER TABLE project_tasks ADD CONSTRAINT test_no_tasks CHECK (false) NOT VALID');

        $this->assertSame(GithubSyncError::InvalidResponse, $this->sync($project));
        $this->assertSame(GithubSyncError::InvalidResponse, Project::findForApi($project->id)->github_sync_error);
    }

    public function test_at_the_task_limit_existing_issues_still_follow_github(): void
    {
        $project = $this->project();
        Http::fakeSequence(self::ISSUES_URL)
            ->push([self::issue(1, 'Bestaand')])
            ->push([self::issue(1, 'Bestaand', 'closed', '2026-12-06T12:00:00Z'), self::issue(2, 'Te veel')]);
        $this->sync($project);
        $now = now();
        Task::query()->insert(array_map(fn (int $i): array => [
            'id' => sprintf('00000000-0000-4000-8000-%012d', $i), 'project_id' => $project->id, 'title' => "T{$i}",
            'position' => $i, 'created_at' => $now, 'updated_at' => $now,
        ], range(1, Task::MAX_PER_PROJECT - 1)));

        $this->assertSame(GithubSyncError::TaskLimit, $this->sync($project));
        $this->assertSame(Task::MAX_PER_PROJECT, Task::query()->count());
        $this->assertNotNull(Task::query()->where('github_issue_number', 1)->sole()->done_at);
        $fresh = Project::findForApi($project->id);
        $this->assertSame(GithubSyncError::TaskLimit, $fresh->github_sync_error);
        $this->assertNotNull($fresh->github_sync_attempted_at);
    }

    public function test_the_command_queues_a_sync_per_active_project_with_a_repository(): void
    {
        Queue::fake();
        $active = $this->project();
        $this->project(null);
        $archived = $this->project();
        $archived->archived_at = now()->toImmutable();
        $archived->save();

        $command = $this->artisan('github:sync');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutputToContain('1 sync(s) klaargezet.')->assertSuccessful()->run();
        Queue::assertPushed(SyncGithubIssuesJob::class, 1);
        Queue::assertPushed(SyncGithubIssuesJob::class, fn (SyncGithubIssuesJob $job): bool => $job->projectId === $active->id);
    }

    public function test_without_token_nothing_is_logged(): void
    {
        config(['services.github.token' => '']);
        Log::shouldReceive('warning')->never();
        $project = $this->project();

        $this->assertSame(GithubSyncError::NoToken, $this->sync($project));
        $this->assertSame(GithubSyncError::NoToken, Project::findForApi($project->id)->github_sync_error);
    }

    public function test_the_job_syncs_one_project(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([self::issue(1, 'Een')])]);
        $project = $this->project();

        (new SyncGithubIssuesJob($project->id))->handle(app(GithubIssueSync::class));
        $this->assertSame(1, Task::query()->count());
    }

    public function test_sync_now_queues_a_job_and_needs_a_repository(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $with = $this->project();
        $without = $this->project(null);

        $this->postJson("/api/projects/{$with->id}/github-sync")->assertAccepted()->assertJsonPath('data.github_repo', 'daniel/dashboard');
        Queue::assertPushed(SyncGithubIssuesJob::class, fn (SyncGithubIssuesJob $job): bool => $job->projectId === $with->id);

        $this->postJson("/api/projects/{$without->id}/github-sync")->assertUnprocessable()->assertJsonValidationErrors('github_repo');
        $this->postJson('/api/projects/00000000-0000-4000-8000-000000000000/github-sync')->assertNotFound();
    }

    public function test_sync_now_requires_login_and_2fa(): void
    {
        $project = $this->project();
        $this->postJson("/api/projects/{$project->id}/github-sync")->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson("/api/projects/{$project->id}/github-sync")->assertForbidden();
    }

    public function test_changing_the_repository_drops_issue_tasks_and_queues_a_sync(): void
    {
        Queue::fake();
        Http::fake([self::ISSUES_URL => Http::response([self::issue(1, 'Issue')])]);
        $project = $this->project();
        $this->sync($project);
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $this->postJson("/api/projects/{$project->id}/tasks", ['title' => 'Lokaal'])->assertCreated();

        $this->patchJson("/api/projects/{$project->id}", ['github_repo' => 'daniel/ander'])->assertOk()
            ->assertJsonPath('data.github_repo', 'daniel/ander')
            ->assertJsonPath('data.github_synced_at', null)
            ->assertJsonPath('data.tasks_total', 1);
        Queue::assertPushed(SyncGithubIssuesJob::class);
        Queue::assertPushed(FetchGithubActivityJob::class, fn (FetchGithubActivityJob $job): bool => $job->projectId === $project->id);

        $this->patchJson("/api/projects/{$project->id}", ['github_repo' => null])->assertOk()->assertJsonPath('data.github_repo', null);
        Queue::assertPushedTimes(SyncGithubIssuesJob::class, 1);
    }

    public function test_a_casing_fix_of_the_repository_keeps_issue_tasks(): void
    {
        Queue::fake();
        Http::fake([self::ISSUES_URL => Http::response([self::issue(1, 'Issue')])]);
        $project = $this->project();
        $this->sync($project);
        $this->actingAs(User::factory()->withTwoFactor()->create());

        $this->patchJson("/api/projects/{$project->id}", ['github_repo' => 'Daniel/Dashboard'])->assertOk()
            ->assertJsonPath('data.github_repo', 'Daniel/Dashboard')
            ->assertJsonPath('data.tasks_total', 1);
        // No issue sync, but the activity (stored per exact name) is fetched again.
        Queue::assertNotPushed(SyncGithubIssuesJob::class);
        Queue::assertPushed(FetchGithubActivityJob::class);
    }

    public function test_the_database_rejects_dot_repository_names(): void
    {
        $project = $this->project();
        $this->expectException(QueryException::class);
        DB::table('projects')->where('id', $project->id)->update(['github_repo' => 'daniel/..']);
    }

    public function test_issue_tasks_follow_github_and_cannot_be_edited_in_the_app(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([self::issue(4, 'Issue')])]);
        $project = $this->project();
        $this->sync($project);
        $task = Task::query()->sole();
        $this->actingAs(User::factory()->withTwoFactor()->create());

        $this->patchJson("/api/projects/{$project->id}/tasks/{$task->id}", ['done' => true])->assertUnprocessable()->assertJsonValidationErrors('done');
        $this->patchJson("/api/projects/{$project->id}/tasks/{$task->id}", ['title' => 'Anders'])->assertUnprocessable();
        $this->deleteJson("/api/projects/{$project->id}/tasks/{$task->id}")->assertUnprocessable();
        $this->patchJson("/api/projects/{$project->id}/tasks/{$task->id}", ['position' => 3])->assertOk()->assertJsonPath('data.position', 3);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidRepos(): iterable
    {
        yield 'no slash' => ['dashboard'];
        yield 'url' => ['https://github.com/daniel/dashboard'];
        yield 'three parts' => ['a/b/c'];
        yield 'dot name' => ['daniel/..'];
        yield 'owner starts with dash' => ['-daniel/x'];
        yield 'space' => ['daniel/my repo'];
        yield 'not a string' => [['daniel/x']];
    }

    #[DataProvider('invalidRepos')]
    public function test_invalid_repository_is_422(mixed $repo): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $this->postJson('/api/projects', ['name' => 'x', 'github_repo' => $repo])->assertUnprocessable()->assertJsonValidationErrors('github_repo');
        $this->postJson('/api/projects', ['name' => 'x', 'github_repo' => 'danieldh00/Basis.project_1'])->assertCreated();
        Queue::assertPushed(SyncGithubIssuesJob::class);
        Queue::assertPushed(FetchGithubActivityJob::class);
    }

    public function test_changing_the_repository_keeps_issue_tasks_somebody_worked_on(): void
    {
        Queue::fake();
        Http::fake([self::ISSUES_URL => Http::response([self::issue(1, 'Besproken'), self::issue(2, 'Met PR'), self::issue(3, 'Kaal')])]);
        $project = $this->project();
        $this->sync($project);
        $owner = User::factory()->withTwoFactor()->create();
        $this->actingAs($owner);
        $discussed = DB::table('project_tasks')->where('title', 'Besproken')->value('id');
        $this->assertIsString($discussed);
        $this->postJson("/api/reports/{$discussed}/comments", ['body' => 'Belangrijke afspraak'])->assertSuccessful();
        DB::table('project_tasks')->where('title', 'Met PR')->update(['pr_number' => 5]);

        $this->patchJson("/api/projects/{$project->id}", ['github_repo' => null])->assertOk()->assertJsonPath('data.tasks_total', 2);

        $this->assertSame(['Besproken', 'Met PR'], DB::table('project_tasks')->orderBy('title')->pluck('title')->all());
        $this->assertDatabaseHas('report_comments', ['report_id' => $discussed, 'body' => 'Belangrijke afspraak']);
        $this->assertDatabaseHas('project_tasks', ['id' => $discussed, 'github_issue_number' => null, 'description' => 'GitHub-issue daniel/dashboard#1']);
        // An ordinary task from now on: the owner may finish it here.
        $this->patchJson("/api/projects/{$project->id}/tasks/{$discussed}", ['done' => true])->assertOk();
        $context = DB::table('audit_log')->where('event', 'project.repository_changed')->where('user_id', $owner->id)->value('context');
        $this->assertIsString($context);
        $this->assertEquals(['project' => $project->id, 'tasks_kept' => 2, 'tasks_removed' => 1], json_decode($context, true));
    }

    public function test_an_issue_that_changes_while_paging_hides_no_other_issue(): void
    {
        $issues = [];
        foreach (range(1, 150) as $n) {
            $issues[$n] = ['updated_at' => sprintf('2026-12-06T09:%02d:%02dZ', intdiv($n, 60), $n % 60)] + self::issue($n, "Issue {$n}");
        }
        $requests = 0;
        // Answers like GitHub does: changed since, oldest change first, a page at a time. After the first page issue 5 changes.
        Http::fake([self::ISSUES_URL => static function (Request $request) use (&$issues, &$requests) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $since = is_string($query['since'] ?? null) ? $query['since'] : '';
            $page = is_numeric($query['page'] ?? null) ? (int) $query['page'] : 1;
            $found = array_values(array_filter($issues, static fn (array $issue): bool => $issue['updated_at'] >= $since));
            usort($found, static fn (array $a, array $b): int => $a['updated_at'] <=> $b['updated_at']);
            if (++$requests === 1) {
                $issues[5]['updated_at'] = '2026-12-06T09:59:00Z';
            }

            return Http::response(array_slice($found, ($page - 1) * 100, 100));
        }]);

        $this->assertNull($this->sync($this->project()));
        $this->assertSame(150, Task::query()->count());
    }
}
