<?php

namespace Tests\Feature\Domains\Monitor;

use App\Domains\Monitor\CheckMonitorJob;
use App\Domains\Monitor\MonitorCredential;
use App\Domains\Project\ProjectMembers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The monitor API (ADR 0071): who sees what, what is accepted, and that a token never comes back.
 */
final class MonitorApiTest extends TestCase
{
    use MonitorFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMonitors();
        // Like the SPA: a stateful Sanctum request has a session, which the password confirmation needs.
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    protected function tearDown(): void
    {
        $this->tearDownMonitors();
        parent::tearDown();
    }

    public function test_guests_get_401_and_users_without_2fa_get_403(): void
    {
        $this->getJson('/api/monitors')->assertUnauthorized();
        $this->postJson('/api/monitors', [])->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/monitors')->assertForbidden();
    }

    public function test_owner_adds_a_url_monitor_which_is_checked_at_once(): void
    {
        Queue::fake();
        $this->owner();
        $project = $this->project();

        $id = $this->postJson('/api/monitors', [
            'name' => 'Webshop',
            'kind' => 'http',
            'url' => 'https://shop.example/',
            'project_id' => $project->id,
            'notify_emails' => ['Ops@Example.com', 'dev@example.com'],
        ])->assertCreated()
            ->assertJsonPath('data.state', 'unknown')
            ->assertJsonPath('data.project.id', $project->id)
            ->assertJsonPath('data.notify_emails.0', 'ops@example.com')
            ->assertJsonPath('data.token', null)
            ->json('data.id');

        Queue::assertPushed(CheckMonitorJob::class, static fn (CheckMonitorJob $job): bool => $job->monitorId === $id);
        $this->assertDatabaseHas('audit_log', ['event' => 'monitor.created']);
    }

    public function test_a_health_monitor_waits_for_its_token(): void
    {
        Queue::fake();
        $this->owner();
        $this->postJson('/api/monitors', ['name' => 'Api', 'kind' => 'health', 'url' => 'https://api.example/health'])->assertCreated();
        Queue::assertNothingPushed();
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidInput(): array
    {
        return [
            'no name' => [['kind' => 'http', 'url' => 'https://a.example/'], 'name'],
            'ftp' => [['name' => 'x', 'kind' => 'http', 'url' => 'ftp://a.example/'], 'url'],
            'user info' => [['name' => 'x', 'kind' => 'http', 'url' => 'https://user:pw@a.example/'], 'url'],
            'loopback' => [['name' => 'x', 'kind' => 'http', 'url' => 'http://127.0.0.1:8080/'], 'url'],
            'localhost' => [['name' => 'x', 'kind' => 'http', 'url' => 'http://localhost/'], 'url'],
            'metadata address' => [['name' => 'x', 'kind' => 'health', 'url' => 'http://169.254.169.254/latest'], 'url'],
            'ipv6 loopback' => [['name' => 'x', 'kind' => 'http', 'url' => 'http://[::1]/'], 'url'],
            'bad kind' => [['name' => 'x', 'kind' => 'ssh', 'url' => 'https://a.example/'], 'kind'],
            'bad status' => [['name' => 'x', 'kind' => 'http', 'url' => 'https://a.example/', 'expected_status' => 700], 'expected_status'],
            'bad level' => [['name' => 'x', 'kind' => 'health', 'url' => 'https://a.example/h', 'min_level' => 'debug'], 'min_level'],
            'bad mail' => [['name' => 'x', 'kind' => 'http', 'url' => 'https://a.example/', 'notify_emails' => ['geen-adres']], 'notify_emails.0'],
            'too many mails' => [['name' => 'x', 'kind' => 'http', 'url' => 'https://a.example/', 'notify_emails' => ['a@e.nl', 'b@e.nl', 'c@e.nl', 'd@e.nl', 'e@e.nl', 'f@e.nl']], 'notify_emails'],
            'unknown project' => [['name' => 'x', 'kind' => 'http', 'url' => 'https://a.example/', 'project_id' => '8b0f1c3a-0000-4000-8000-000000000000'], 'project_id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_refused(array $input, string $field): void
    {
        Queue::fake();
        $this->owner();
        $this->postJson('/api/monitors', $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('monitors', 0);
    }

    public function test_names_are_unique_and_the_kind_cannot_change(): void
    {
        Queue::fake();
        $this->owner();
        $first = $this->monitor('http', ['name' => 'Een']);
        $second = $this->monitor('http', ['name' => 'Twee', 'url' => 'https://twee.example/']);

        $this->patchJson("/api/monitors/{$second->id}", ['name' => 'Een'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson("/api/monitors/{$first->id}", ['kind' => 'health'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->patchJson("/api/monitors/{$first->id}", ['name' => 'Een', 'expected_status' => 301])->assertOk()->assertJsonPath('data.expected_status', 301);
    }

    public function test_a_changed_address_starts_the_log_cursor_over(): void
    {
        Queue::fake();
        $this->owner();
        $monitor = $this->monitor('health');
        $monitor->forceFill(['log_cursor' => 'abc'])->save();

        $this->patchJson("/api/monitors/{$monitor->id}", ['url' => 'https://other.example/health'])->assertOk();
        $this->assertNull($monitor->fresh()?->log_cursor);
    }

    public function test_a_changed_address_drops_the_stored_token(): void
    {
        Queue::fake();
        $this->owner();
        $monitor = $this->monitor('health');
        $this->assertTrue(MonitorCredential::query()->where('monitor_id', $monitor->id)->exists());

        $this->patchJson("/api/monitors/{$monitor->id}", ['url' => 'https://other.example/health'])->assertOk()
            ->assertJsonPath('data.token', null)->assertJsonPath('data.state', 'unknown')->assertJsonPath('data.last_error', 'no_secret');
        $this->assertFalse(MonitorCredential::query()->where('monitor_id', $monitor->id)->exists());
        Queue::assertNothingPushed();
    }

    public function test_the_token_needs_a_confirmed_password_and_never_comes_back(): void
    {
        Queue::fake();
        $this->owner();
        $monitor = $this->monitor('health');
        MonitorCredential::query()->where('monitor_id', $monitor->id)->delete();
        $token = 'monitor-token-0123456789abcdefABCDEF';

        $this->putJson("/api/monitors/{$monitor->id}/credentials", ['token' => $token])->assertStatus(423);

        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->putJson("/api/monitors/{$monitor->id}/credentials", ['token' => 'kort'])->assertUnprocessable();
        $response = $this->putJson("/api/monitors/{$monitor->id}/credentials", ['token' => $token])
            ->assertOk()->assertJsonPath('data.token.hint', 'CDEF');
        $this->assertStringNotContainsString($token, $response->getContent() ?: '');
        $this->assertStringNotContainsString($token, (string) $this->getJson("/api/monitors/{$monitor->id}")->assertOk()->getContent());

        // Encrypted at rest.
        $stored = DB::table('monitor_credentials')->where('monitor_id', $monitor->id)->value('token');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString($token, $stored);
        $this->assertSame($token, MonitorCredential::query()->where('monitor_id', $monitor->id)->firstOrFail()->token);
        Queue::assertPushed(CheckMonitorJob::class);

        $this->deleteJson("/api/monitors/{$monitor->id}/credentials")->assertNoContent();
        $this->assertDatabaseCount('monitor_credentials', 0);
    }

    public function test_a_url_monitor_has_no_token(): void
    {
        $this->owner();
        $monitor = $this->monitor('http');
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->putJson("/api/monitors/{$monitor->id}/credentials", ['token' => str_repeat('x', 40)])->assertUnprocessable();
    }

    public function test_check_now_queues_a_check_and_delete_removes_the_monitor(): void
    {
        Queue::fake();
        $this->owner();
        $monitor = $this->monitor('http');

        $this->postJson("/api/monitors/{$monitor->id}/check")->assertStatus(202);
        Queue::assertPushed(CheckMonitorJob::class);

        $this->deleteJson("/api/monitors/{$monitor->id}")->assertNoContent();
        $this->assertDatabaseCount('monitors', 0);
        $this->getJson("/api/monitors/{$monitor->id}")->assertNotFound();
    }

    public function test_a_member_sees_only_monitors_of_their_projects_without_address_or_mail(): void
    {
        $shared = $this->project('Gedeeld');
        $other = $this->project('Privé');
        $member = User::factory()->member()->withTwoFactor()->create();
        app(ProjectMembers::class)->sync($member->id, [$shared->id]);
        $mine = $this->monitor('http', ['name' => 'Mijn', 'project_id' => $shared->id, 'notify_emails' => ['ops@example.com']]);
        $this->monitor('http', ['name' => 'Niet van mij', 'url' => 'https://x.example/', 'project_id' => $other->id]);
        $this->monitor('http', ['name' => 'Zonder project', 'url' => 'https://y.example/']);
        $this->monitor('http', ['name' => 'Tweede', 'url' => 'https://z.example/', 'project_id' => $shared->id]);

        $response = $this->actingAs($member)->getJson('/api/monitors')->assertOk()->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.name', 'Mijn')->assertJsonPath('data.1.name', 'Tweede');
        $first = $response->json('data.0');
        $this->assertIsArray($first);
        $this->assertArrayNotHasKey('url', $first);
        $this->assertArrayNotHasKey('notify_emails', $first);
        $this->assertArrayNotHasKey('token', $first);

        $this->getJson("/api/monitors/{$mine->id}")->assertForbidden();
        $this->postJson('/api/monitors', ['name' => 'x', 'kind' => 'http', 'url' => 'https://a.example/'])->assertForbidden();
        $this->deleteJson("/api/monitors/{$mine->id}")->assertForbidden();
    }

    public function test_a_builder_cannot_see_monitors(): void
    {
        $this->actingAs(User::factory()->builder()->withTwoFactor()->create())->getJson('/api/monitors')->assertForbidden();
    }
}
