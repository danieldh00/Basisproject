<?php

namespace Tests\Feature\Domains\Status;

use App\Domains\Audit\AuditEntry;
use App\Domains\Status\AppVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** "Nu updaten" (ADR 0046): the app only drops a request file; the host script does the work and reports back. */
final class SelfUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const array SPA = ['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'];

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/selfupdate-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/request', 0777, true);
        mkdir($this->root.'/status', 0777, true);
        config(['update.request_dir' => $this->root.'/request', 'update.status_dir' => $this->root.'/status', 'app.version' => '1.3.9']);
        Cache::forever(AppVersion::CACHE_KEY, [
            'release' => ['tag' => 'v1.4.0', 'url' => 'https://github.com/o/r/releases/tag/v1.4.0', 'at' => '2026-12-09T10:00:00+00:00'],
            'head' => null,
            'checked_at' => '2026-12-10T12:00:00+00:00',
            'error' => null,
        ]);
        $this->withHeaders(self::SPA);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function owner(): User
    {
        return User::factory()->withTwoFactor()->create();
    }

    private function confirmed(User $user): self
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    /** @return array<string, mixed> */
    private function requestFile(): array
    {
        $request = json_decode((string) file_get_contents($this->root.'/request/request.json'), true);
        $this->assertIsArray($request);

        /** @var array<string, mixed> $request */
        return $request;
    }

    /** @param array<string, mixed> $run */
    private function writeRun(array $run): void
    {
        file_put_contents($this->root.'/status/run.json', json_encode($run));
    }

    public function test_owner_requests_an_update_which_drops_a_file_and_is_audited(): void
    {
        $owner = $this->owner();

        $this->confirmed($owner)->postJson('/api/app/update')->assertStatus(202)->assertJsonPath('data.pending', true);

        $request = $this->requestFile();
        $this->assertFalse($request['force']);
        $this->assertSame(['requested_at', 'force'], array_keys($request));
        $this->assertTrue(AuditEntry::query()->where('event', 'app.update_requested')->where('user_id', $owner->id)->exists());
    }

    public function test_starting_needs_a_password_confirmation_and_login(): void
    {
        $this->postJson('/api/app/update')->assertStatus(401);
        $this->actingAs($this->owner())->postJson('/api/app/update')->assertStatus(423);
        $this->assertFileDoesNotExist($this->root.'/request/request.json');
    }

    public function test_a_member_cannot_see_or_start_it(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        $this->confirmed($member)->getJson('/api/app/update')->assertForbidden();
        $this->confirmed($member)->postJson('/api/app/update')->assertForbidden();
        $this->assertFileDoesNotExist($this->root.'/request/request.json');
    }

    public function test_no_second_request_while_one_is_waiting_or_running(): void
    {
        $owner = $this->owner();
        $this->confirmed($owner)->postJson('/api/app/update')->assertStatus(202);
        $this->confirmed($owner)->postJson('/api/app/update')->assertStatus(409);

        unlink($this->root.'/request/request.json');
        $this->writeRun(['state' => 'bezig', 'step' => 'starten', 'trigger' => 'aanvraag', 'startedAt' => now()->utc()->toIso8601ZuluString(), 'finishedAt' => '', 'message' => 'Bezig']);
        $this->confirmed($owner)->postJson('/api/app/update')->assertStatus(409);
    }

    public function test_a_few_tries_do_not_lock_the_button_for_minutes(): void
    {
        $owner = $this->owner();
        for ($try = 1; $try <= 6; $try++) {
            $this->confirmed($owner)->postJson('/api/app/update')->assertStatus(202);
            unlink($this->root.'/request/request.json'); // the host picked it up
        }
        $this->confirmed($owner)->postJson('/api/app/update')->assertStatus(429);

        $this->travel(61)->seconds();
        $this->confirmed($owner)->postJson('/api/app/update')->assertStatus(202);
    }

    public function test_nothing_to_install_is_refused(): void
    {
        config(['app.version' => '1.4.0']);
        $this->confirmed($this->owner())->postJson('/api/app/update')->assertStatus(409);
        $this->assertFileDoesNotExist($this->root.'/request/request.json');
    }

    public function test_retry_after_a_failed_run_asks_for_force_even_without_a_new_version(): void
    {
        config(['app.version' => '1.4.0']);
        $this->writeRun(['state' => 'mislukt', 'step' => 'terugzetten', 'trigger' => 'timer', 'startedAt' => '2026-12-10T10:00:00Z', 'finishedAt' => '2026-12-10T10:03:00Z', 'message' => 'Terug naar de vorige versie']);

        $this->confirmed($this->owner())->postJson('/api/app/update', ['force' => true])->assertStatus(202);
        $this->assertTrue($this->requestFile()['force']);
    }

    public function test_not_set_up_on_this_host(): void
    {
        config(['update.request_dir' => '', 'update.status_dir' => '']);
        $owner = $this->owner();

        $this->confirmed($owner)->getJson('/api/app/update')->assertOk()->assertJsonPath('data.supported', false)->assertJsonPath('data.run', null);
        $this->confirmed($owner)->postJson('/api/app/update')->assertStatus(409);
    }

    public function test_report_of_the_host_is_shown_and_sanitised(): void
    {
        $this->writeRun(['state' => 'geslaagd', 'step' => 'klaar', 'trigger' => 'aanvraag', 'startedAt' => '2026-12-10T10:00:00Z', 'finishedAt' => '2026-12-10T10:02:00Z', 'message' => "Klaar\n<b>x</b>"]);

        $this->confirmed($this->owner())->getJson('/api/app/update')->assertOk()
            ->assertJsonPath('data.supported', true)
            ->assertJsonPath('data.run.state', 'geslaagd')
            ->assertJsonPath('data.run.finished_at', '2026-12-10T10:02:00Z')
            ->assertJsonPath('data.run.message', 'Klaar <b>x</b>');

        $this->writeRun(['state' => 'hacked', 'step' => 'x']);
        $this->confirmed($this->owner())->getJson('/api/app/update')->assertJsonPath('data.run', null);

        file_put_contents($this->root.'/status/run.json', '{kapot');
        $this->confirmed($this->owner())->getJson('/api/app/update')->assertJsonPath('data.run', null);
    }

    public function test_a_run_that_stays_busy_for_too_long_counts_as_failed(): void
    {
        $this->writeRun(['state' => 'bezig', 'step' => 'starten', 'trigger' => 'timer', 'startedAt' => now()->subHour()->utc()->format('Y-m-d\TH:i:s\Z'), 'finishedAt' => '', 'message' => 'Bezig']);

        $this->confirmed($this->owner())->getJson('/api/app/update')->assertOk()->assertJsonPath('data.run.state', 'mislukt');
    }

    public function test_a_symlinked_report_is_ignored(): void
    {
        file_put_contents($this->root.'/elders.json', '{"state":"geslaagd"}');
        symlink($this->root.'/elders.json', $this->root.'/status/run.json');

        $this->confirmed($this->owner())->getJson('/api/app/update')->assertJsonPath('data.run', null);
        unlink($this->root.'/elders.json');
    }
}
