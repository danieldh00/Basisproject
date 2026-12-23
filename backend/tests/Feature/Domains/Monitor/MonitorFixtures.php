<?php

namespace Tests\Feature\Domains\Monitor;

use App\Domains\Monitor\Client\SslExpiry;
use App\Domains\Monitor\Monitor;
use App\Domains\Monitor\MonitorCredential;
use App\Domains\Monitor\MonitorUrl;
use App\Domains\Project\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Shared set-up of the status monitor tests (ADR 0071): no pause between the two calls of a check, no real DNS,
 * and no request that a test did not fake.
 */
trait MonitorFixtures
{
    protected function setUpMonitors(): void
    {
        config(['services.monitors.retry_delay_ms' => 0, 'services.monitors.failures_before_down' => 2]);
        MonitorUrl::$resolver = static fn (string $host): array => ['93.184.216.34'];
        SslExpiry::$reader = static fn (string $host, int $port): ?CarbonImmutable => null;
        Http::preventStrayRequests();
    }

    /**
     * Replaces the fakes instead of adding to them (the first matching stub of a Factory wins), so a test can change the answer between runs.
     *
     * @param  array<string, mixed>  $stubs
     */
    protected function fakeHttp(array $stubs): void
    {
        $factory = new Factory;
        Http::swap($factory);
        $factory->preventStrayRequests();
        $factory->fake($stubs);
    }

    protected function tearDownMonitors(): void
    {
        MonitorUrl::$resolver = null;
        SslExpiry::$reader = null;
    }

    protected function owner(): User
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user);

        return $user;
    }

    protected function project(string $name = 'Webshop'): Project
    {
        return Project::query()->create(['name' => $name, 'status' => 'active']);
    }

    /** @param  array<string, mixed>  $attributes */
    protected function monitor(string $kind = 'http', array $attributes = []): Monitor
    {
        $monitor = new Monitor;
        $monitor->fill([
            'name' => 'Site',
            'kind' => $kind,
            'url' => $kind === 'health' ? 'https://app.example/health' : 'https://site.example/',
            'notify_emails' => [],
            ...$attributes,
        ]);
        $monitor->save();
        if ($kind === 'health') {
            MonitorCredential::query()->create(['monitor_id' => $monitor->id, 'token' => str_repeat('a', 40), 'token_hint' => 'aaaa']);
        }

        return Monitor::findForApi($monitor->id);
    }

    /** @return list<array{id: string, title: string, description: string, done_at: string|null, status: string}> */
    protected function tickets(string $projectId): array
    {
        $tickets = [];
        foreach (DB::table('project_tasks')->select(['id', 'title', 'description', 'done_at', 'status'])->where('project_id', $projectId)->orderBy('created_at')->orderBy('id')->get() as $row) {
            $tickets[] = [
                'id' => is_string($row->id) ? $row->id : '',
                'title' => is_string($row->title) ? $row->title : '',
                'description' => is_string($row->description) ? $row->description : '',
                'done_at' => is_string($row->done_at) ? $row->done_at : null,
                'status' => is_string($row->status) ? $row->status : '',
            ];
        }

        return $tickets;
    }
}
