<?php

namespace Tests\Feature\Domains\Status;

use App\Domains\Status\AppVersion;
use App\Domains\Status\CheckLatestVersionJob;
use App\Models\User;
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Instellingen → Versie (ADR 0044): installed and latest version, and "update available". */
final class AppVersionTest extends TestCase
{
    use RefreshDatabase;

    private const array SPA = ['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'];

    private const string SHA = 'abcdef0123456789abcdef0123456789abcdef01';

    /** @param array<string, mixed> $override */
    private function cache(array $override = []): void
    {
        Cache::forever(AppVersion::CACHE_KEY, $override + [
            'release' => ['tag' => 'v1.4.0', 'url' => 'https://github.com/o/r/releases/tag/v1.4.0', 'at' => '2026-12-09T10:00:00+00:00'],
            'head' => ['sha' => self::SHA, 'url' => 'https://github.com/o/r/commit/'.self::SHA, 'at' => '2026-12-10T10:00:00+00:00'],
            'checked_at' => '2026-12-10T12:00:00+00:00',
            'error' => null,
        ]);
    }

    private function owner(): void
    {
        $this->withHeaders(self::SPA)->actingAs(User::factory()->withTwoFactor()->create());
    }

    public function test_release_build_behind_latest_release_has_update(): void
    {
        config(['app.version' => '1.3.9']);
        $this->cache();
        $this->owner();

        $this->getJson('/api/app/version')->assertOk()->assertJson(['data' => [
            'installed' => '1.3.9', 'channel' => 'release', 'commit' => null, 'update_available' => true,
        ]])->assertJsonPath('data.mcp', fn (mixed $mcp): bool => is_string($mcp) && $mcp !== '');
    }

    public function test_it_says_when_the_stack_on_the_server_is_older(): void
    {
        $folder = sys_get_temp_dir().'/stack-'.bin2hex(random_bytes(4));
        mkdir($folder);
        config(['app.stack' => ['shipped' => "$folder/shipped.yaml", 'server' => "$folder/server.yaml"]]);
        $this->owner();

        // A build outside an image has no file of its own to compare.
        $this->getJson('/api/app/version')->assertOk()->assertJsonPath('data.stack_outdated', null);
        file_put_contents("$folder/shipped.yaml", 'image: postgres:17@sha256:new');
        $this->getJson('/api/app/version')->assertJsonPath('data.stack_outdated', true);
        file_put_contents("$folder/server.yaml", 'image: postgres:17@sha256:old');
        $this->getJson('/api/app/version')->assertJsonPath('data.stack_outdated', true);
        file_put_contents("$folder/server.yaml", 'image: postgres:17@sha256:new');
        $this->getJson('/api/app/version')->assertJsonPath('data.stack_outdated', false);
        File::deleteDirectory($folder);
    }

    public function test_release_build_on_latest_has_no_update(): void
    {
        config(['app.version' => '1.4.0']);
        $this->cache();
        $this->owner();

        $this->getJson('/api/app/version')->assertOk()->assertJsonPath('data.update_available', false);
    }

    public function test_master_build_compares_commit_with_head(): void
    {
        config(['app.version' => '0.0.0-abcdef012345']);
        $this->cache();
        $this->owner();
        $this->getJson('/api/app/version')->assertJsonPath('data.channel', 'master')->assertJsonPath('data.commit', 'abcdef012345')
            ->assertJsonPath('data.update_available', false);

        $this->cache(['head' => ['sha' => str_repeat('1', 40), 'url' => 'https://github.com/o/r/commit/1', 'at' => '2026-12-10T10:00:00+00:00']]);
        $this->getJson('/api/app/version')->assertJsonPath('data.update_available', true);
    }

    public function test_unknown_when_nothing_checked_or_local_build(): void
    {
        config(['app.version' => '1.0.0']);
        $this->owner();
        $this->getJson('/api/app/version')->assertOk()->assertJsonPath('data.latest', null)->assertJsonPath('data.update_available', null);

        config(['app.version' => '0.0.0']);
        $this->cache();
        $this->getJson('/api/app/version')->assertJsonPath('data.channel', 'unknown')->assertJsonPath('data.update_available', null);
    }

    public function test_requires_login(): void
    {
        $this->getJson('/api/app/version')->assertUnauthorized();
    }

    public function test_job_stores_latest_release_and_head_anonymously(): void
    {
        config(['app.repository' => 'o/r', 'services.github.token' => '']);
        Http::fake([
            'https://api.github.com/repos/o/r/releases/latest' => Http::response(['tag_name' => 'v1.5.0', 'html_url' => 'https://github.com/o/r/releases/tag/v1.5.0', 'published_at' => '2026-12-10T09:00:00Z']),
            'https://api.github.com/repos/o/r/commits*' => Http::response([[
                'sha' => self::SHA, 'html_url' => 'https://github.com/o/r/commit/'.self::SHA,
                'commit' => ['message' => 'x', 'committer' => ['date' => '2026-12-10T09:30:00Z'], 'author' => ['name' => 'A']], 'author' => ['login' => 'a'],
            ]]),
            'https://api.github.com/repos/o/r' => Http::response(['default_branch' => 'master']),
        ]);

        CheckLatestVersionJob::dispatchSync();

        $latest = AppVersion::latest();
        $this->assertNotNull($latest);
        $this->assertSame('v1.5.0', $latest['release']['tag'] ?? null);
        $this->assertSame(self::SHA, $latest['head']['sha'] ?? null);
        $this->assertNull($latest['error']);
        Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('Authorization'));
    }

    public function test_failed_check_keeps_previous_answer_and_records_reason(): void
    {
        config(['app.repository' => 'o/r', 'services.github.token' => '']);
        $this->cache();
        Http::fake(['*' => Http::response(['message' => 'Not Found'], 404)]);

        CheckLatestVersionJob::dispatchSync();

        $latest = AppVersion::latest();
        $this->assertNotNull($latest);
        $this->assertSame('not_found', $latest['error'] ?? null);
        $this->assertSame('v1.4.0', $latest['release']['tag'] ?? null);
    }

    public function test_owner_can_queue_a_fresh_check(): void
    {
        Queue::fake();
        $this->owner();

        $this->postJson('/api/app/version/check')->assertStatus(202)->assertJsonPath('data.queued', true);
        Queue::assertPushed(CheckLatestVersionJob::class);
    }

    public function test_check_is_queued_even_when_a_stale_unique_lock_exists(): void
    {
        Cache::lock(UniqueLock::getKey(new CheckLatestVersionJob), 300)->get();
        Queue::fake();
        $this->owner();

        $this->postJson('/api/app/version/check')->assertStatus(202);
        Queue::assertPushed(CheckLatestVersionJob::class);
    }

    public function test_check_needs_login(): void
    {
        $this->withHeaders(self::SPA)->postJson('/api/app/version/check')->assertUnauthorized();
    }
}
