<?php

namespace Tests\Feature\Domains\Github;

use App\Domains\Github\App\ConvertGithubManifestJob;
use App\Domains\Github\App\GithubAppFlow;
use App\Domains\Github\GithubApp;
use App\Domains\Github\GithubAuth;
use App\Domains\Project\FetchGithubActivityJob;
use App\Domains\Project\ImportGithubRepos;
use App\Domains\Project\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * GitHub koppeling as a GitHub App (ADR 0021): manifest flow with state, installation check as the app,
 * repositories become projects, short-lived tokens, disconnecting. GitHub is faked; the JWT is signed for real.
 */
final class GithubAppTest extends TestCase
{
    use RefreshDatabase;

    private const array SPA = ['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'];

    private string $privateKey;

    /** @var list<array<string, mixed>> what the fake installation currently gives access to */
    private array $repositories = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.github.token' => '', 'services.github.api_url' => 'https://api.github.com']);
        Http::preventStrayRequests();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $pem);
        $this->assertIsString($pem);
        $this->privateKey = $pem;
        $this->withHeaders(self::SPA);
    }

    private function owner(bool $confirmed = true): User
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user);
        if ($confirmed) {
            $this->withSession(['auth.password_confirmed_at' => time()]);
        }

        return $user;
    }

    private function storedApp(?int $installationId = null): GithubApp
    {
        $app = GithubApp::query()->create([
            'app_id' => 4242, 'slug' => 'dashboard-abc123', 'name' => 'Dashboard abc123', 'owner_login' => 'daniel',
            'html_url' => 'https://github.com/apps/dashboard-abc123', 'client_id' => 'Iv1.client', 'client_secret' => 'client-geheim',
            'private_key' => $this->privateKey, 'webhook_secret' => null,
        ]);
        if ($installationId !== null) {
            $app->installation_id = $installationId;
            $app->installation_account = 'daniel';
            $app->save();
        }

        return $app;
    }

    /**
     * @param  list<array<string, mixed>>  $repositories
     */
    private function fakeInstallation(array $repositories, int $appId = 4242): void
    {
        $this->repositories = $repositories;
        Http::fake([
            'https://api.github.com/app/installations/77/access_tokens' => Http::response(['token' => 'ghs_installatietoken', 'expires_at' => now()->addHour()->toIso8601ZuluString()], 201),
            'https://api.github.com/app/installations/77' => Http::response(['app_id' => $appId, 'account' => ['login' => 'daniel'], 'html_url' => 'https://github.com/settings/installations/77']),
            'https://api.github.com/installation/repositories*' => fn () => Http::response(['total_count' => count($this->repositories), 'repositories' => $this->repositories]),
            'https://api.github.com/repos/*' => Http::response([]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function repo(int $id, string $fullName, ?string $description = null): array
    {
        return ['id' => $id, 'full_name' => $fullName, 'name' => explode('/', $fullName)[1], 'description' => $description];
    }

    public function test_guests_get_401_and_users_without_2fa_get_403(): void
    {
        $this->getJson('/api/github/app')->assertUnauthorized();
        $this->postJson('/api/github/app/permissions')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/github/app')->assertForbidden();
        $this->postJson('/api/github/app/permissions')->assertForbidden();
    }

    public function test_status_without_app(): void
    {
        $this->owner();
        $this->getJson('/api/github/app')->assertOk()
            ->assertExactJson(['data' => ['app' => null, 'installation' => null, 'pending' => null, 'error' => null]]);
    }

    public function test_manifest_needs_a_confirmed_password_and_asks_read_only_permissions(): void
    {
        $this->owner(false);
        $this->postJson('/api/github/app/manifest')->assertStatus(423);

        $this->withSession(['auth.password_confirmed_at' => time()]);
        $data = $this->postJson('/api/github/app/manifest')->assertOk()->json('data');
        $this->assertIsArray($data);
        $this->assertIsString($data['action']);
        $this->assertStringStartsWith('https://github.com/settings/apps/new?state=', $data['action']);
        $this->assertIsString($data['manifest']);
        $manifest = json_decode($data['manifest'], true);
        $this->assertIsArray($manifest);
        $this->assertSame(['metadata' => 'read', 'issues' => 'read', 'contents' => 'read', 'pull_requests' => 'read', 'actions' => 'read'], $manifest['default_permissions']);
        $this->assertFalse($manifest['public']);
        $this->assertSame(rtrim(config()->string('app.url'), '/').'/instellingen/koppelingen/github/aangemaakt', $manifest['redirect_url']);
    }

    public function test_created_refuses_a_foreign_state_and_stores_the_app_encrypted(): void
    {
        Http::fake(['https://api.github.com/app-manifests/code123/conversions' => Http::response([
            'id' => 4242, 'slug' => 'dashboard-abc123', 'name' => 'Dashboard abc123', 'owner' => ['login' => 'daniel'],
            'html_url' => 'https://github.com/apps/dashboard-abc123', 'client_id' => 'Iv1.client', 'client_secret' => 'client-geheim',
            'pem' => $this->privateKey, 'webhook_secret' => null,
        ], 201)]);
        $this->owner();
        $action = $this->postJson('/api/github/app/manifest')->assertOk()->json('data.action');
        $this->assertIsString($action);
        parse_str((string) parse_url($action, PHP_URL_QUERY), $query);
        $state = $query['state'] ?? null;
        $this->assertIsString($state);

        $this->postJson('/api/github/app/created', ['code' => 'code123', 'state' => str_repeat('x', 40)])
            ->assertUnprocessable()->assertJsonValidationErrors(['state']);
        $this->assertDatabaseCount('github_apps', 0);

        // The wrong attempt used the state up: start again, then finish with the right one.
        $action = $this->postJson('/api/github/app/manifest')->assertOk()->json('data.action');
        $this->assertIsString($action);
        parse_str((string) parse_url($action, PHP_URL_QUERY), $query);
        $this->postJson('/api/github/app/created', ['code' => 'code123', 'state' => $query['state']])->assertStatus(202);

        $this->getJson('/api/github/app')->assertOk()
            ->assertJsonPath('data.app.slug', 'dashboard-abc123')
            ->assertJsonPath('data.app.settings_url', 'https://github.com/settings/apps/dashboard-abc123')
            ->assertJsonPath('data.installation', null)
            ->assertJsonPath('data.pending', null);
        $raw = DB::table('github_apps')->value('private_key');
        $this->assertIsString($raw);
        $this->assertStringNotContainsString('BEGIN', $raw);
        $this->assertDatabaseHas('audit_log', ['event' => 'github_app.created']);
    }

    public function test_installing_links_the_installation_and_turns_repositories_into_projects(): void
    {
        $this->storedApp();
        $this->fakeInstallation([self::repo(1, 'daniel/dashboard', 'Het dashboard'), self::repo(2, 'daniel/website')]);
        $this->owner();

        $url = $this->postJson('/api/github/app/install')->assertOk()->json('data.url');
        $this->assertIsString($url);
        $this->assertStringStartsWith('https://github.com/apps/dashboard-abc123/installations/new?state=', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->postJson('/api/github/app/installed', ['installation_id' => 77, 'state' => $query['state']])->assertStatus(202);

        $this->getJson('/api/github/app')->assertOk()
            ->assertJsonPath('data.installation.account', 'daniel')
            ->assertJsonPath('data.installation.url', 'https://github.com/settings/installations/77');
        $this->assertSame(['daniel/dashboard', 'daniel/website'], Project::query()->orderBy('github_repo')->pluck('github_repo')->all());
        $this->assertSame('Het dashboard', Project::query()->where('github_repo', 'daniel/dashboard')->value('description'));
        // The issue sync used the installation token, signed in as the app (JWT) to get it.
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/repos/daniel/dashboard/issues')
            && $request->hasHeader('Authorization', 'Bearer ghs_installatietoken'));
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/access_tokens')
            && is_string($authorization = $request->header('Authorization')[0] ?? null)
            && preg_match('/^Bearer [\w-]+\.[\w-]+\.[\w-]+$/', $authorization) === 1);
    }

    public function test_an_installation_of_another_app_is_refused(): void
    {
        $this->storedApp();
        $this->fakeInstallation([], appId: 9999);
        $this->owner();
        $url = $this->postJson('/api/github/app/install')->assertOk()->json('data.url');
        $this->assertIsString($url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->postJson('/api/github/app/installed', ['installation_id' => 77, 'state' => $query['state']])->assertStatus(202);
        $this->getJson('/api/github/app')->assertOk()->assertJsonPath('data.installation', null)->assertJsonPath('data.error', 'not_found');
    }

    public function test_import_matches_existing_projects_follows_renames_and_never_recreates_deleted_ones(): void
    {
        $this->storedApp(77);
        $manual = Project::query()->create(['name' => 'Handmatig', 'github_repo' => 'Daniel/Dashboard']);
        $this->fakeInstallation([self::repo(1, 'daniel/dashboard'), self::repo(2, 'daniel/website')]);
        $import = app(ImportGithubRepos::class);

        Queue::fake();
        $created = $import->import();
        $this->assertCount(1, $created);
        Queue::assertPushed(FetchGithubActivityJob::class, fn (FetchGithubActivityJob $job): bool => $job->projectId === $created[0]);
        $this->assertSame(2, Project::query()->count());
        $this->assertDatabaseHas('github_repo_imports', ['repo_id' => 1, 'project_id' => $manual->id]);

        Project::query()->whereKey($created[0])->delete();
        $this->assertSame([], $import->import());
        $this->assertSame(1, Project::query()->count());

        $this->repositories = [self::repo(1, 'daniel/dashboard-nieuw')];
        $import->import();
        $this->assertSame('daniel/dashboard-nieuw', Project::query()->whereKey($manual->id)->value('github_repo'));
    }

    public function test_a_rename_leaves_a_repository_the_owner_chose_since_alone(): void
    {
        $this->storedApp(77);
        $this->fakeInstallation([self::repo(1, 'daniel/website'), self::repo(2, 'daniel/shop'), self::repo(3, 'daniel/Blog')]);
        Queue::fake();
        $import = app(ImportGithubRepos::class);
        $import->import();
        $byName = Project::query()->pluck('id', 'name');
        Project::query()->whereKey($byName['website'])->update(['github_repo' => 'daniel/website-v2']);
        Project::query()->whereKey($byName['shop'])->update(['github_repo' => null]);
        Project::query()->whereKey($byName['Blog'])->update(['github_repo' => 'daniel/blog']);

        // A new repository takes the old name of a renamed one, and comes first in the answer.
        $this->repositories = [self::repo(4, 'daniel/blog'), self::repo(1, 'daniel/website-old'), self::repo(2, 'daniel/shop-old'), self::repo(3, 'daniel/blog-old')];
        $created = $import->import();

        $this->assertSame('daniel/website-v2', Project::query()->whereKey($byName['website'])->value('github_repo'));
        $this->assertNull(Project::query()->whereKey($byName['shop'])->value('github_repo'));
        $this->assertSame('daniel/blog-old', Project::query()->whereKey($byName['Blog'])->value('github_repo'));
        $this->assertCount(1, $created);
        $this->assertSame('daniel/blog', Project::query()->whereKey($created[0])->value('github_repo'));
        $this->assertDatabaseHas('github_repo_imports', ['repo_id' => 1, 'full_name' => 'daniel/website-old']);
    }

    public function test_without_app_the_file_token_is_the_fallback(): void
    {
        config(['services.github.token' => 'bestand-token']);
        $this->assertSame('bestand-token', app(GithubAuth::class)->token());
    }

    public function test_an_unreadable_cached_token_is_treated_as_a_miss(): void
    {
        $this->storedApp(77);
        $this->fakeInstallation([]);
        Cache::put('github:installation-token', 'geen-geldige-versleuteling', 600);

        $this->assertSame('ghs_installatietoken', app(GithubAuth::class)->token());
        $this->assertNotSame('geen-geldige-versleuteling', Cache::get('github:installation-token'));
    }

    public function test_a_second_app_is_refused(): void
    {
        $this->storedApp();
        $this->owner();
        $this->postJson('/api/github/app/manifest')->assertUnprocessable()->assertJsonValidationErrors(['app']);
    }

    public function test_the_installation_token_is_cached_until_forgotten(): void
    {
        $this->storedApp(77);
        $this->fakeInstallation([]);
        $auth = app(GithubAuth::class);

        $auth->token();
        $auth->token();
        Http::assertSentCount(1);

        GithubAuth::forgetToken();
        $auth->token();
        Http::assertSentCount(2);
    }

    public function test_a_long_installation_token_is_accepted(): void
    {
        $this->storedApp(77);
        $long = 'ghs_'.str_repeat('a', 700);
        Http::fake([
            'https://api.github.com/app/installations/77/access_tokens' => Http::response(['token' => $long, 'expires_at' => now()->addHour()->toIso8601ZuluString()], 201),
        ]);

        $this->assertSame($long, app(GithubAuth::class)->token());
    }

    public function test_an_unexpected_job_failure_ends_the_flow(): void
    {
        GithubAppFlow::start(GithubAppFlow::CREATING);
        (new ConvertGithubManifestJob('code', null))->failed(new RuntimeException('db'));

        $this->assertSame(['pending' => null, 'error' => 'invalid_response'], GithubAppFlow::current());
    }

    public function test_disconnect_needs_a_confirmed_password_and_uninstalls(): void
    {
        $this->storedApp(77);
        Http::fake(['https://api.github.com/app/installations/77' => Http::response(null, 204)]);
        $this->owner(false);
        $this->deleteJson('/api/github/app')->assertStatus(423);

        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->deleteJson('/api/github/app')->assertOk()->assertJsonPath('data.app', null);
        $this->assertDatabaseCount('github_apps', 0);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/app/installations/77'));
        $this->assertDatabaseHas('audit_log', ['event' => 'github_app.deleted']);
    }

    public function test_install_without_app_and_bad_input_are_422(): void
    {
        $this->owner();
        $this->postJson('/api/github/app/install')->assertUnprocessable()->assertJsonValidationErrors(['app']);
        $this->postJson('/api/github/app/created', ['code' => 'a b', 'state' => 'kort'])->assertUnprocessable()->assertJsonValidationErrors(['code', 'state']);
        $this->postJson('/api/github/app/installed', ['installation_id' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['installation_id', 'state']);
    }

    public function test_a_fresh_token_records_permissions_and_the_status_lists_the_missing_ones(): void
    {
        $this->storedApp(77);
        Http::fake([
            'https://api.github.com/app/installations/77/access_tokens' => Http::response([
                'token' => 'ghs_installatietoken', 'expires_at' => now()->addHour()->toIso8601ZuluString(),
                'permissions' => ['issues' => 'read', 'metadata' => 'read', 'contents' => 'read', 'members' => 'read'],
            ], 201),
        ]);
        $this->owner();
        // Unknown before the first token: nothing is reported missing yet.
        $this->getJson('/api/github/app')->assertOk()->assertJsonPath('data.installation.missing_permissions', []);

        $this->postJson('/api/github/app/permissions')->assertStatus(202);

        $status = $this->getJson('/api/github/app')->assertOk()
            ->assertJsonPath('data.installation.permissions_url', 'https://github.com/settings/apps/dashboard-abc123/permissions');
        $this->assertSame([
            ['name' => 'pull_requests', 'purpose' => 'open pull requests'],
            ['name' => 'actions', 'purpose' => 'CI-status'],
        ], $status->json('data.installation.missing_permissions'));
        $this->assertNotNull($status->json('data.installation.permissions_checked_at'));
        $this->assertEqualsCanonicalizing(['metadata' => 'read', 'issues' => 'read', 'contents' => 'read'], GithubApp::query()->firstOrFail()->permissions);
    }

    public function test_refreshing_permissions_drops_the_cached_token_and_needs_an_installation(): void
    {
        $this->owner();
        $this->postJson('/api/github/app/permissions')->assertUnprocessable();

        $this->storedApp(77);
        $this->fakeInstallation([]);
        Cache::put('github:installation-token', 'oud');
        $this->postJson('/api/github/app/permissions')->assertStatus(202);
        Http::assertSentCount(1);
        $this->assertNotSame('oud', Cache::get('github:installation-token'));
        // That answer had no permissions object: unknown, so nothing is recorded and nothing reported missing.
        $app = GithubApp::query()->firstOrFail();
        $this->assertNull($app->permissions);
        $this->assertNull($app->permissions_checked_at);
        $this->getJson('/api/github/app')->assertOk()->assertJsonPath('data.installation.missing_permissions', []);
    }
}
