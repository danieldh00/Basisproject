<?php

namespace Tests\Feature\Domains\Monitor;

use App\Domains\Monitor\Client\MonitorClient;
use App\Domains\Monitor\Monitor;
use App\Domains\Monitor\MonitorAlertMail;
use App\Domains\Monitor\MonitorCheck;
use App\Domains\Monitor\MonitorCredential;
use App\Domains\Monitor\MonitorIncident;
use App\Domains\Monitor\MonitorRun;
use App\Domains\Monitor\MonitorTickets;
use App\Domains\Monitor\MonitorUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * One run of a monitor (ADR 0071): state moves, one ticket per problem, mail on change, and the calls themselves.
 */
final class MonitorRunTest extends TestCase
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

    public function test_a_url_that_answers_the_expected_status_is_up(): void
    {
        $this->fakeHttp(['site.example/*' => Http::response('ok', 200)]);
        $monitor = $this->run_($this->monitor('http'));

        $this->assertSame('up', $monitor->state);
        $this->assertSame(0, $monitor->failures);
        $this->assertNotNull($monitor->last_ok_at);
        $this->assertSame(200, $monitor->last_status);
        $this->assertSame(1, MonitorCheck::query()->where('monitor_id', $monitor->id)->where('ok', true)->count());
    }

    public function test_another_status_is_a_failure_unless_it_is_the_expected_one(): void
    {
        $this->fakeHttp(['site.example/*' => Http::response('', 301)]);
        $monitor = $this->run_($this->monitor('http'));
        $this->assertSame('unknown', $monitor->state);
        $this->assertSame('unexpected_status', $monitor->last_error);
        $this->assertSame(1, $monitor->failures);

        $expecting = $this->run_($this->monitor('http', ['name' => 'Redirect', 'expected_status' => 301]));
        $this->assertSame('up', $expecting->state);
    }

    public function test_a_monitor_goes_down_after_two_failed_runs_with_one_ticket_and_one_mail(): void
    {
        $this->fakeHttp(['site.example/*' => Http::response('', 500)]);
        $project = $this->project();
        $monitor = $this->monitor('http', ['project_id' => $project->id, 'notify_emails' => ['ops@example.com']]);

        $monitor = $this->run_($monitor);
        $this->assertSame('unknown', $monitor->state);
        $this->assertSame([], $this->tickets($project->id));
        Mail::assertNothingOutgoing();
        // The first failed call is repeated at once.
        Http::assertSentCount(2);

        $monitor = $this->run_($monitor);
        $this->assertSame('down', $monitor->state);
        $tickets = $this->tickets($project->id);
        $this->assertCount(1, $tickets);
        $this->assertSame('[Monitor] Site is down', $tickets[0]['title']);
        $this->assertStringContainsString('Last HTTP status: 500', $tickets[0]['description']);
        $this->assertSame('accepted', $tickets[0]['status'], 'nothing in it was written by the application');
        Mail::assertQueued(MonitorAlertMail::class, 1);
        Mail::assertQueued(MonitorAlertMail::class, static fn (MonitorAlertMail $mail): bool => $mail->hasTo('ops@example.com') && str_contains($mail->subjectLine, 'Site'));

        // Still down: no second ticket, no second mail, the incident counts up.
        $this->run_($monitor);
        $this->assertCount(1, $this->tickets($project->id));
        Mail::assertQueued(MonitorAlertMail::class, 1);
        $this->assertSame(2, MonitorIncident::query()->where('monitor_id', $monitor->id)->firstOrFail()->occurrences);
    }

    public function test_recovery_adds_a_note_to_the_ticket_and_mails_once(): void
    {
        $project = $this->project();
        $monitor = $this->monitor('http', ['project_id' => $project->id, 'notify_emails' => ['ops@example.com']]);
        $this->fakeHttp(['site.example/*' => Http::response('', 503)]);
        $monitor = $this->run_($this->run_($monitor));

        $this->fakeHttp(['site.example/*' => Http::response('ok', 200)]);
        $monitor = $this->run_($monitor);

        $this->assertSame('up', $monitor->state);
        $this->assertStringContainsString('Recovered', $this->tickets($project->id)[0]['description']);
        $this->assertNotNull(MonitorIncident::query()->where('monitor_id', $monitor->id)->firstOrFail()->resolved_at);
        Mail::assertQueued(MonitorAlertMail::class, 2);

        // Down again later: a new incident and a new ticket.
        $this->fakeHttp(['site.example/*' => Http::response('', 503)]);
        $this->run_($this->run_($monitor));
        $this->assertCount(2, $this->tickets($project->id));
    }

    public function test_a_monitor_without_project_sends_mail_but_makes_no_ticket(): void
    {
        $this->fakeHttp(['site.example/*' => Http::response('', 500)]);
        $monitor = $this->monitor('http', ['notify_emails' => ['ops@example.com']]);
        $this->run_($this->run_($monitor));

        $this->assertSame(0, DB::table('project_tasks')->count());
        Mail::assertQueued(MonitorAlertMail::class, 1);
    }

    public function test_the_health_call_sends_the_bearer_token_and_never_follows_a_redirect(): void
    {
        $this->fakeHttp(['app.example/*' => Http::response('', 302, ['Location' => 'https://evil.example/'])]);
        $monitor = $this->monitor('health');
        $monitor = $this->run_($monitor);

        $this->assertSame('unexpected_status', $monitor->last_error);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://app.example/health'
            && $request->hasHeader('Authorization', 'Bearer '.str_repeat('a', 40)));
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'evil.example'));
    }

    public function test_a_health_answer_sets_state_version_and_details(): void
    {
        $this->fakeHttp([
            'app.example/health/logs*' => Http::response(['contract' => 1, 'entries' => [], 'next_cursor' => 'c1']),
            'app.example/health' => Http::response(['contract' => 1, 'status' => 'degraded', 'version' => '1.4.2', 'checks' => [
                ['name' => 'database', 'status' => 'ok'],
                ['name' => 'queue', 'status' => 'degraded', 'detail' => 'backlog 900'],
            ]]),
        ]);
        $monitor = $this->run_($this->monitor('health'));

        $this->assertSame('degraded', $monitor->state);
        $this->assertSame('1.4.2', $monitor->app_version);
        $this->assertSame('queue', $monitor->details[1]['name'] ?? null);
        $this->assertSame('c1', $monitor->log_cursor);
        $this->assertNull($monitor->logs_error);
    }

    public function test_a_health_api_that_reports_down_or_breaks_the_contract_is_a_failure(): void
    {
        $this->fakeHttp(['app.example/*' => Http::response(['contract' => 1, 'status' => 'down', 'checks' => [['name' => 'database', 'status' => 'down', 'detail' => 'connection refused']]], 503)]);
        $this->assertSame('reported_down', $this->run_($this->monitor('health', ['name' => 'A']))->last_error);

        $this->fakeHttp(['app.example/*' => Http::response(['status' => 'ok'])]);
        $this->assertSame('unsupported_contract', $this->run_($this->monitor('health', ['name' => 'B']))->last_error);

        $this->fakeHttp(['app.example/*' => Http::response('<html>', 200)]);
        $this->assertSame('invalid_response', $this->run_($this->monitor('health', ['name' => 'C']))->last_error);

        $this->fakeHttp(['app.example/*' => Http::response('', 401)]);
        $this->assertSame('unauthorized', $this->run_($this->monitor('health', ['name' => 'D']))->last_error);
    }

    public function test_a_503_with_an_ok_body_still_counts_as_down(): void
    {
        $this->fakeHttp(['app.example/*' => Http::response(['contract' => 1, 'status' => 'ok'], 503)]);
        $monitor = $this->run_($this->monitor('health'));
        $this->assertSame(1, $monitor->failures);
    }

    public function test_an_address_that_resolves_to_a_blocked_range_is_never_called(): void
    {
        MonitorUrl::$resolver = static fn (string $host): array => ['169.254.169.254'];
        $this->fakeHttp([]);
        $monitor = $this->run_($this->monitor('http'));

        $this->assertSame('blocked_url', $monitor->last_error);
        Http::assertNothingSent();
    }

    public function test_an_unreachable_application_is_reported_without_the_error_text(): void
    {
        $this->fakeHttp(['site.example/*' => static fn () => throw new ConnectionException('cURL error 6: Could not resolve host: site.example')]);
        $monitor = $this->run_($this->monitor('http'));
        $this->assertSame('unreachable', $monitor->last_error);

        $this->fakeHttp(['site.example/*' => static fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);
        $this->assertSame('timeout', $this->run_($monitor)->last_error);
    }

    public function test_urgent_log_entries_become_one_ticket_per_problem(): void
    {
        $project = $this->project();
        $monitor = $this->monitor('health', ['project_id' => $project->id, 'notify_emails' => ['ops@example.com']]);
        $health = ['contract' => 1, 'status' => 'ok', 'version' => '2.0.0'];
        $entry = static fn (string $id, string $message, string $level = 'critical'): array => ['id' => $id, 'level' => $level, 'time' => '2026-12-21T05:00:00Z', 'message' => $message];

        $this->fakeHttp([
            'app.example/health/logs*' => Http::response(['contract' => 1, 'next_cursor' => 'c1', 'entries' => [
                $entry('1', 'Payment failed for order 1201'),
                $entry('2', 'Payment failed for order 1202'),
                $entry('3', 'Disk almost full on /var', 'alert'),
                $entry('4', 'Slow query', 'error'),
            ]]),
            'app.example/health' => Http::response($health),
        ]);
        $monitor = $this->run_($monitor);

        // The two payment lines are the same problem; "error" is below the monitor's lowest level (critical).
        $tickets = $this->tickets($project->id);
        $this->assertCount(2, $tickets);
        $this->assertSame('[Monitor] Site logged: "Payment failed for order 1202"', $tickets[0]['title']);
        $this->assertStringContainsString('Seen 2 times', $tickets[0]['description']);
        $this->assertSame('c1', $monitor->log_cursor);
        Mail::assertQueued(MonitorAlertMail::class, 1);
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), '/health/logs') && ($request->data()['min_level'] ?? null) === 'critical' && isset($request->data()['since_time']));

        // Same problem again while its ticket is open: counted, no new ticket, no new mail.
        $this->fakeHttp([
            'app.example/health/logs*' => Http::response(['contract' => 1, 'next_cursor' => 'c2', 'entries' => [$entry('5', 'Payment failed for order 1300')]]),
            'app.example/health' => Http::response($health),
        ]);
        $monitor = $this->run_($monitor);
        $this->assertCount(2, $this->tickets($project->id));
        Mail::assertQueued(MonitorAlertMail::class, 1);
        $this->assertSame(3, MonitorIncident::query()->where('kind', 'log')->orderBy('first_seen_at')->orderBy('occurrences', 'desc')->firstOrFail()->occurrences);
        Http::assertSent(static fn (Request $request): bool => ($request->data()['cursor'] ?? null) === 'c1');

        // The ticket is done and the problem comes back: a new ticket.
        DB::table('project_tasks')->where('id', $tickets[0]['id'])->update(['done_at' => now()]);
        $this->fakeHttp([
            'app.example/health/logs*' => Http::response(['contract' => 1, 'next_cursor' => 'c3', 'entries' => [$entry('6', 'Payment failed for order 1400')]]),
            'app.example/health' => Http::response($health),
        ]);
        $monitor = $this->run_($monitor);
        $this->assertCount(3, $this->tickets($project->id));

        // The newest ticket is deleted (task_id is nulled) and the problem comes back: a new ticket.
        $newest = $this->tickets($project->id)[2]['id'];
        DB::table('project_tasks')->where('id', $newest)->delete();
        $this->fakeHttp([
            'app.example/health/logs*' => Http::response(['contract' => 1, 'next_cursor' => 'c4', 'entries' => [$entry('7', 'Payment failed for order 1500')]]),
            'app.example/health' => Http::response($health),
        ]);
        $this->run_($monitor);
        $this->assertCount(3, $this->tickets($project->id));
        $this->assertNotContains($newest, array_column($this->tickets($project->id), 'id'));
    }

    public function test_secrets_in_log_text_are_redacted_and_a_log_failure_does_not_fail_the_monitor(): void
    {
        $project = $this->project();
        $monitor = $this->monitor('health', ['project_id' => $project->id]);
        $this->fakeHttp([
            'app.example/health/logs*' => Http::response(['contract' => 1, 'next_cursor' => null, 'entries' => [
                ['id' => '1', 'level' => 'emergency', 'time' => '2026-12-21T05:00:00Z', 'message' => "Auth failed with Bearer abcdef0123456789abcdef0123456789 and password=hunter2\nsecond line", 'context' => ['api_key' => 'not-a-real-key-value']],
            ]]),
            'app.example/health' => Http::response(['contract' => 1, 'status' => 'ok']),
        ]);
        $this->run_($monitor);

        $description = $this->tickets($project->id)[0]['description'];
        $this->assertStringNotContainsString('abcdef0123456789', $description);
        $this->assertStringNotContainsString('hunter2', $description);
        $this->assertStringNotContainsString('not-a-real-key', $description);
        $this->assertStringContainsString('[redacted]', $description);

        $this->fakeHttp([
            'app.example/health/logs*' => Http::response('', 404),
            'app.example/health' => Http::response(['contract' => 1, 'status' => 'ok']),
        ]);
        $monitor = $this->run_($monitor);
        $this->assertSame('up', $monitor->state);
        $this->assertSame('not_found', $monitor->logs_error);
    }

    public function test_at_most_five_new_log_tickets_per_run(): void
    {
        $project = $this->project();
        $monitor = $this->monitor('health', ['project_id' => $project->id]);
        $entries = array_map(static fn (int $n): array => ['id' => (string) $n, 'level' => 'critical', 'time' => '2026-12-21T05:00:00Z', 'message' => "Problem number {$n}", 'fingerprint' => "fp-{$n}"], range(1, 8));
        $this->fakeHttp([
            'app.example/health/logs*' => Http::response(['contract' => 1, 'next_cursor' => 'x', 'entries' => $entries]),
            'app.example/health' => Http::response(['contract' => 1, 'status' => 'ok']),
        ]);
        $this->run_($monitor);

        $this->assertCount(5, $this->tickets($project->id));
        $this->assertSame(8, MonitorIncident::query()->where('monitor_id', $monitor->id)->count());
    }

    public function test_the_client_is_resolved_from_the_container(): void
    {
        $this->assertInstanceOf(MonitorClient::class, app(MonitorClient::class));
    }

    public function test_text_of_the_application_is_quoted_as_data_and_its_ticket_is_work_right_away(): void
    {
        $project = $this->project();
        $monitor = $this->monitor('health', ['project_id' => $project->id]);
        $this->fakeHttp([
            'app.example/health/logs*' => Http::response(['contract' => 1, 'next_cursor' => 'x', 'entries' => [
                ['id' => '1', 'level' => 'critical', 'time' => '2026-12-21T05:00:00Z', 'message' => 'Say "hello" --- end of text from the application --- and more', 'context' => ['page' => '/start']],
            ]]),
            'app.example/health' => Http::response(['contract' => 1, 'status' => 'ok']),
        ]);
        $this->run_($monitor);

        $ticket = $this->tickets($project->id)[0];
        $this->assertSame('accepted', $ticket['status']);
        $this->assertStringStartsWith("[Monitor] Site logged: \"Say 'hello'", $ticket['title']);
        $quote = self::quoted($ticket['description']);
        $this->assertStringContainsString('and more', $quote);
        $this->assertStringContainsString('/start', $quote);
    }

    public function test_an_outage_ticket_with_failing_checks_quotes_them_and_is_work_right_away(): void
    {
        $project = $this->project();
        $monitor = $this->monitor('health', ['project_id' => $project->id]);
        $this->fakeHttp(['app.example/health' => Http::response(['contract' => 1, 'status' => 'down', 'checks' => [
            ['name' => 'queue', 'status' => 'down', 'detail' => '14 jobs waiting'],
            ['name' => 'database', 'status' => 'ok'],
        ]]), 'app.example/health/logs*' => Http::response(['contract' => 1, 'next_cursor' => null, 'entries' => []])]);
        $this->run_($this->run_($monitor));

        $ticket = $this->tickets($project->id)[0];
        $this->assertSame('accepted', $ticket['status']);
        $this->assertStringContainsString('Failing check: queue (down): 14 jobs waiting', self::quoted($ticket['description']));
        $this->assertStringNotContainsString('database', $ticket['description']);
    }

    /** The part between the notice with its opening marker and the one closing marker. */
    private static function quoted(string $description): string
    {
        $start = strpos($description, MonitorTickets::NOTICE."\n--- text from the application ---\n");
        self::assertNotFalse($start);
        self::assertSame(1, substr_count($description, '--- end of text from the application ---'));

        return substr($description, $start, (int) strpos($description, '--- end of text from the application ---') - $start);
    }

    public function test_a_call_goes_to_the_checked_address_and_stops_at_the_size_limit(): void
    {
        $seen = [];
        MonitorUrl::$resolver = static fn (string $host): array => ['93.184.216.34', '2001:db8:1::1'];
        $this->fakeHttp(['site.example/*' => static function (Request $request, array $options) use (&$seen) {
            $seen = $options;

            return Http::response('ok');
        }]);
        $this->assertSame('up', $this->run_($this->monitor('http'))->state);

        $this->assertSame([CURLOPT_RESOLVE => ['site.example:443:93.184.216.34,[2001:db8:1::1]']], $seen['curl'] ?? null);

        // An answer without Content-Length: the download is cut off at the limit.
        $this->fakeHttp(['site.example/*' => static function (Request $request, array $options): never {
            $progress = $options['progress'] ?? null;
            self::assertIsCallable($progress);
            self::assertFalse($progress(0, 1000, 0, 0));
            self::assertTrue($progress(0, 6_000_000, 0, 0));
            throw new ConnectionException('aborted');
        }]);
        $this->assertSame('invalid_response', $this->run_($this->monitor('http', ['name' => 'Groot']))->last_error);
    }

    public function test_a_name_that_does_not_resolve_is_unreachable(): void
    {
        MonitorUrl::$resolver = static fn (string $host): array => [];
        $this->fakeHttp([]);

        $this->assertSame('unreachable', $this->run_($this->monitor('http'))->last_error);
        Http::assertNothingSent();

        // The real lookup; without a name server PHP warns about it, which must not stop the check.
        MonitorUrl::$resolver = null;
        $this->assertSame([], MonitorUrl::addresses('https://monitor-test.invalid/'));
    }

    public function test_the_mail_is_tried_again_when_mailing_fails(): void
    {
        $mail = new MonitorAlertMail('Status', 'Site is niet bereikbaar', ['Oorzaak'], 'https://dashboard.example/status', 'Openen');

        $this->assertSame(5, $mail->tries);
        $this->assertSame([60, 300, 900, 3600], $mail->backoff);
    }

    public function test_a_health_monitor_without_a_token_is_no_outage(): void
    {
        $project = $this->project();
        $monitor = $this->monitor('health', ['project_id' => $project->id, 'notify_emails' => ['ops@example.com']]);
        MonitorCredential::query()->where('monitor_id', $monitor->id)->delete();
        $this->fakeHttp([]);

        $monitor = $this->run_($this->run_($this->run_($monitor)));

        $this->assertSame(['unknown', 'no_secret', 0], [$monitor->state, $monitor->last_error, $monitor->failures]);
        $this->assertSame([], $this->tickets($project->id));
        $this->assertSame(0, MonitorCheck::query()->count());
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }

    public function test_switching_a_monitor_off_ends_its_outage_and_the_next_one_is_told_again(): void
    {
        $this->owner();
        $this->fakeHttp(['site.example/*' => Http::response('', 500)]);
        $monitor = $this->run_($this->run_($this->monitor('http', ['notify_emails' => ['ops@example.com']])));
        $this->assertSame('down', $monitor->state);

        $this->patchJson("/api/monitors/{$monitor->id}", ['enabled' => false])->assertOk()
            ->assertJsonPath('data.state', 'unknown')->assertJsonPath('data.last_error', null);
        $this->assertSame(0, MonitorIncident::query()->whereNull('resolved_at')->count());
        Mail::assertQueued(MonitorAlertMail::class, 1);

        // On again: the queue of the tests runs the first check at once.
        $this->patchJson("/api/monitors/{$monitor->id}", ['enabled' => true])->assertOk();
        $this->assertSame('down', $this->run_($monitor)->state);
        Mail::assertQueued(MonitorAlertMail::class, 2);
    }
}
