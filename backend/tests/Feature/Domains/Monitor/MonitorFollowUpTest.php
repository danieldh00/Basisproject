<?php

namespace Tests\Feature\Domains\Monitor;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\ListMonitorsTool;
use App\Domains\Monitor\Client\SslExpiry;
use App\Domains\Monitor\Monitor;
use App\Domains\Monitor\MonitorAlertMail;
use App\Domains\Monitor\MonitorIncident;
use App\Domains\Monitor\MonitorRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Status monitor follow-up (ADR 0072): maintenance mute, certificate expiry and the list-monitors MCP tool.
 */
final class MonitorFollowUpTest extends TestCase
{
    use MonitorFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMonitors();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        $this->tearDownMonitors();
        parent::tearDown();
    }

    private function run_(Monitor $monitor): Monitor
    {
        app(MonitorRun::class)->run(Monitor::findForApi($monitor->id));

        return Monitor::findForApi($monitor->id);
    }

    public function test_a_muted_monitor_goes_down_without_ticket_or_mail_and_alerts_after_the_mute(): void
    {
        $this->fakeHttp(['site.example/*' => Http::response('', 500)]);
        $project = $this->project();
        $monitor = $this->monitor('http', ['project_id' => $project->id, 'notify_emails' => ['ops@example.com'], 'muted_until' => CarbonImmutable::now()->addHour()]);

        $monitor = $this->run_($monitor);
        $monitor = $this->run_($monitor);
        $this->assertSame('down', $monitor->state);
        $this->assertSame([], $this->tickets($project->id));
        $this->assertSame(0, MonitorIncident::query()->count());
        Mail::assertNothingOutgoing();

        $monitor->forceFill(['muted_until' => CarbonImmutable::now()->subMinute()])->save();
        $this->run_($monitor);
        $this->assertCount(1, $this->tickets($project->id));
        Mail::assertQueued(MonitorAlertMail::class, 1);
    }

    public function test_the_mute_can_be_set_and_cleared_over_the_api_and_has_a_limit(): void
    {
        Queue::fake();
        $this->owner();
        $monitor = $this->monitor('http');

        $until = CarbonImmutable::now()->addHours(4)->utc()->toIso8601ZuluString();
        $this->patchJson("/api/monitors/{$monitor->id}", ['muted_until' => $until])->assertOk()->assertJsonPath('data.muted_until', $until);
        $this->patchJson("/api/monitors/{$monitor->id}", ['muted_until' => null])->assertOk()->assertJsonPath('data.muted_until', null);
        $this->patchJson("/api/monitors/{$monitor->id}", ['muted_until' => CarbonImmutable::now()->subHour()->toIso8601ZuluString()])->assertUnprocessable()->assertJsonValidationErrors('muted_until');
        $this->patchJson("/api/monitors/{$monitor->id}", ['muted_until' => CarbonImmutable::now()->addDays(40)->toIso8601ZuluString()])->assertUnprocessable()->assertJsonValidationErrors('muted_until');
    }

    public function test_an_expiring_certificate_makes_one_ticket_and_closes_when_renewed(): void
    {
        $this->fakeHttp(['site.example/*' => Http::response('ok', 200)]);
        $project = $this->project();
        $monitor = $this->monitor('http', ['project_id' => $project->id, 'notify_emails' => ['ops@example.com']]);
        SslExpiry::$reader = static fn (string $host, int $port): CarbonImmutable => CarbonImmutable::now()->addDays(5);

        $monitor = $this->run_($monitor);
        $this->assertNotNull($monitor->ssl_expires_at);
        $tickets = $this->tickets($project->id);
        $this->assertCount(1, $tickets);
        $this->assertStringContainsString('certificate expires', $tickets[0]['title']);
        Mail::assertQueued(MonitorAlertMail::class, 1);

        // Checked at most every 6 hours: no second ticket, and no second call.
        $monitor = $this->run_($monitor);
        $this->assertCount(1, $this->tickets($project->id));

        // Renewed: the incident closes.
        $monitor->forceFill(['ssl_checked_at' => CarbonImmutable::now()->subHours(7)])->save();
        SslExpiry::$reader = static fn (string $host, int $port): CarbonImmutable => CarbonImmutable::now()->addDays(80);
        $monitor = $this->run_($monitor);
        $this->assertNotNull(MonitorIncident::query()->where('kind', 'ssl')->firstOrFail()->resolved_at);
        $this->assertCount(1, $this->tickets($project->id));
    }

    public function test_a_certificate_far_from_expiry_makes_no_ticket_and_a_plain_http_address_is_not_read(): void
    {
        $this->fakeHttp(['site.example/*' => Http::response('ok', 200), 'plain.example/*' => Http::response('ok', 200)]);
        $project = $this->project();
        $far = $this->monitor('http', ['project_id' => $project->id]);
        $plain = $this->monitor('http', ['name' => 'Plain', 'url' => 'http://plain.example/', 'project_id' => $project->id]);
        $calls = 0;
        SslExpiry::$reader = static function (string $host, int $port) use (&$calls): CarbonImmutable {
            $calls++;

            return CarbonImmutable::now()->addDays(60);
        };

        $this->run_($far);
        $plain = $this->run_($plain);
        $this->assertSame(1, $calls);
        $this->assertNull($plain->ssl_expires_at);
        $this->assertSame([], $this->tickets($project->id));
    }

    public function test_a_changed_address_forgets_the_certificate(): void
    {
        Queue::fake();
        $this->owner();
        $monitor = $this->monitor('http');
        $monitor->forceFill(['ssl_expires_at' => CarbonImmutable::now()->addDays(3), 'ssl_checked_at' => CarbonImmutable::now()])->save();

        $this->patchJson("/api/monitors/{$monitor->id}", ['url' => 'https://other.example/'])->assertOk()->assertJsonPath('data.ssl_expires_at', null);
    }

    public function test_the_mcp_tool_lists_monitors_with_the_worst_state_and_filters_by_project(): void
    {
        $owner = $this->owner();
        $project = $this->project();
        $this->monitor('http', ['name' => 'Up one', 'project_id' => $project->id])->forceFill(['state' => 'up'])->save();
        $this->monitor('http', ['name' => 'Down one', 'url' => 'https://down.example/'])->forceFill(['state' => 'down', 'last_error' => 'timeout'])->save();

        DashboardServer::actingAs($owner)->tool(ListMonitorsTool::class, [])->assertOk()
            ->assertStructuredContentPath('worst_state', 'down')
            ->assertSee('Down one')
            ->assertSee('timeout');
        DashboardServer::actingAs($owner)->tool(ListMonitorsTool::class, ['project' => $project->id])->assertOk()
            ->assertStructuredContentPath('worst_state', 'up')
            ->assertSee('Up one')
            ->assertDontSee('Down one');
        DashboardServer::actingAs($owner)->tool(ListMonitorsTool::class, ['project' => 'Bestaat niet'])->assertHasErrors();
    }

    public function test_a_monitor_that_is_switched_off_does_not_count_for_the_worst_state(): void
    {
        $owner = $this->owner();
        $on = $this->monitor('http', ['name' => 'On']);
        $on->forceFill(['state' => 'up'])->save();
        $this->monitor('http', ['name' => 'Off', 'url' => 'https://off.example/', 'enabled' => false])->forceFill(['state' => 'unknown'])->save();

        DashboardServer::actingAs($owner)->tool(ListMonitorsTool::class, [])->assertOk()
            ->assertStructuredContentPath('worst_state', 'up')
            ->assertSee('Off');

        $on->forceFill(['enabled' => false])->save();
        DashboardServer::actingAs($owner)->tool(ListMonitorsTool::class, [])->assertOk()
            ->assertStructuredContentPath('worst_state', null);
    }

    public function test_the_mcp_tool_is_for_the_owner_only(): void
    {
        $member = User::factory()->withTwoFactor()->create(['role' => 'member']);
        DashboardServer::actingAs($member)->tool(ListMonitorsTool::class, [])->assertHasErrors();
    }
}
