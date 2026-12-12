<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\MailLogEntry;
use App\Domains\Mail\TestMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\PendingCommand;
use RuntimeException;
use Tests\TestCase;

/** Instellingen → Maillog (ADR 0049): every send attempt is logged; only the owner reads it. */
final class MailLogTest extends TestCase
{
    use RefreshDatabase;

    private const array SPA = ['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'];

    private function graph(int $status): void
    {
        config([
            'mail.default' => 'graph',
            'mail.from.address' => 'dashboard@example.test',
            'services.microsoft_graph.tenant_id' => 'tenant-1',
            'services.microsoft_graph.client_id' => 'client-1',
            'services.microsoft_graph.client_secret' => 'secret-1',
        ]);
        $this->app->forgetInstance(GraphTokenProvider::class);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', $status),
        ]);
    }

    public function test_a_sent_mail_is_logged(): void
    {
        $this->graph(202);
        MailLogEntry::query()->delete();

        Mail::to('eigenaar@example.test')->send(new TestMail);

        $entry = MailLogEntry::query()->firstOrFail();
        $this->assertSame('sent', $entry->status);
        $this->assertSame('eigenaar@example.test', $entry->recipients);
        $this->assertSame('Dashboard: testmail', $entry->subject);
        $this->assertNull($entry->error);
    }

    public function test_a_failed_attempt_is_logged_with_its_error(): void
    {
        $this->graph(403);
        MailLogEntry::query()->delete();

        try {
            Mail::to('eigenaar@example.test')->send(new TestMail);
            $this->fail('Send should throw.');
        } catch (RuntimeException) {
        }

        $entry = MailLogEntry::query()->firstOrFail();
        $this->assertSame('failed', $entry->status);
        $this->assertStringContainsString('HTTP 403', (string) $entry->error);
    }

    public function test_owner_lists_the_log_and_can_filter_failed(): void
    {
        $this->withHeaders(self::SPA)->actingAs(User::factory()->withTwoFactor()->create());
        MailLogEntry::query()->delete();
        MailLogEntry::query()->create(['status' => 'sent', 'recipients' => 'a@example.test', 'subject' => 'Een', 'created_at' => now()->subMinute()]);
        MailLogEntry::query()->create(['status' => 'failed', 'recipients' => 'b@example.test', 'subject' => 'Twee', 'error' => 'kapot', 'created_at' => now()]);

        $this->getJson('/api/mail-log')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.subject', 'Twee');
        $this->getJson('/api/mail-log?status=failed')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.error', 'kapot');
    }

    public function test_unknown_status_is_422(): void
    {
        $this->withHeaders(self::SPA)->actingAs(User::factory()->withTwoFactor()->create());

        $this->getJson('/api/mail-log?status=foo')->assertUnprocessable();
        $this->getJson('/api/mail-log?status[]=failed')->assertUnprocessable();
    }

    public function test_guest_gets_401(): void
    {
        $this->withHeaders(self::SPA)->getJson('/api/mail-log')->assertUnauthorized();
    }

    public function test_member_gets_403(): void
    {
        $this->withHeaders(self::SPA)->actingAs(User::factory()->member()->withTwoFactor()->create());

        $this->getJson('/api/mail-log')->assertForbidden();
    }

    public function test_prune_removes_only_old_rows(): void
    {
        MailLogEntry::query()->delete();
        MailLogEntry::query()->create(['status' => 'sent', 'recipients' => 'a@example.test', 'subject' => 'Oud', 'created_at' => now()->subDays(91)]);
        MailLogEntry::query()->create(['status' => 'sent', 'recipients' => 'a@example.test', 'subject' => 'Nieuw', 'created_at' => now()->subDays(89)]);

        $command = $this->artisan('mail:prune-log');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertSuccessful()->run();

        $this->assertSame(['Nieuw'], MailLogEntry::query()->pluck('subject')->all());
    }
}
