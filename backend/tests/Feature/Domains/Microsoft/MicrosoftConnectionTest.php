<?php

namespace Tests\Feature\Domains\Microsoft;

use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\TestMail;
use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Microsoft\MicrosoftFlow;
use App\Domains\Microsoft\Setup\PollMicrosoftLoginJob;
use App\Domains\Microsoft\Setup\StartMicrosoftLoginJob;
use App\Domains\Microsoft\Setup\VerifyMicrosoftConnectionJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The Microsoft 365 koppeling (ADR 0045): owner-only screen routes, the sign-in with a code, the Entra app, the shared
 * mailbox with its scope, the check that the scope holds, and mail going out through the connection. Microsoft is faked.
 */
final class MicrosoftConnectionTest extends TestCase
{
    use RefreshDatabase;

    private const array SPA = ['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'];

    private const string MAILBOX = 'dashboard@dashboard.example';

    /** @var list<array{cmdlet: string, parameters: array<string, mixed>}> */
    private array $exchangeCalls = [];

    private int $mailboxStatus = 200;

    private int $otherMailboxStatus = 403;

    private bool $mailboxExists = false;

    /** @var array<string, mixed>|null */
    private ?array $scopeError = null;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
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

    private static function field(Request $request, string $key): string
    {
        $value = $request[$key];

        return is_string($value) ? $value : '';
    }

    /** One fake for everything Microsoft: sign-in codes, Graph (app setup + probes + send), Exchange admin API. */
    private function fakeMicrosoft(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_ends_with($url, '/devicecode')) {
                return Http::response(['device_code' => 'dev-'.self::field($request, 'client_id'), 'user_code' => 'ABCD-1234', 'verification_uri' => 'https://microsoft.com/devicelogin', 'expires_in' => 900, 'interval' => 5]);
            }
            if (str_contains($url, 'organizations/oauth2/v2.0/token')) {
                return Http::response(['access_token' => 'admin-token-'.self::field($request, 'client_id')]);
            }
            if (str_contains($url, '00000000-0000-4000-8000-000000000001/oauth2/v2.0/token')) {
                return Http::response(['access_token' => 'app-token', 'expires_in' => 3599]);
            }
            if (str_contains($url, '/adminapi/beta/')) {
                /** @var array{CmdletName: string, Parameters: array<string, mixed>} $input */
                $input = $request->data()['CmdletInput'];
                $this->exchangeCalls[] = ['cmdlet' => $input['CmdletName'], 'parameters' => $input['Parameters']];
                if ($input['CmdletName'] === 'Get-Mailbox' && ! $this->mailboxExists) {
                    return Http::response(['error' => ['code' => 'ManagementObjectNotFoundException', 'message' => 'not found']], 404);
                }

                if ($input['CmdletName'] === 'New-ManagementScope' && $this->scopeError !== null) {
                    return Http::response($this->scopeError, 400);
                }

                return Http::response(['value' => []]);
            }
            if (str_starts_with($url, 'https://graph.microsoft.com/v1.0/organization')) {
                return Http::response(['value' => [['id' => '00000000-0000-4000-8000-000000000001']]]);
            }
            if (str_starts_with($url, 'https://graph.microsoft.com/v1.0/me')) {
                return Http::response(['userPrincipalName' => 'Admin@dashboard.example']);
            }
            if (str_starts_with($url, 'https://graph.microsoft.com/v1.0/applications?')) {
                return Http::response(['value' => []]);
            }
            if ($url === 'https://graph.microsoft.com/v1.0/applications') {
                return Http::response(['id' => 'app-object', 'appId' => 'client-1'], 201);
            }
            if (str_starts_with($url, 'https://graph.microsoft.com/v1.0/servicePrincipals?')) {
                return Http::response(['value' => []]);
            }
            if ($url === 'https://graph.microsoft.com/v1.0/servicePrincipals') {
                return Http::response(['id' => 'sp-object'], 201);
            }
            if (str_ends_with($url, '/addPassword')) {
                return Http::response(['secretText' => 'the-secret'], 200);
            }
            if (str_contains($url, '/users/'.rawurlencode(self::MAILBOX).'/mailFolders')) {
                return Http::response(['value' => []], $this->mailboxStatus);
            }
            if (str_contains($url, '/users/admin%40dashboard.example/mailFolders')) {
                return Http::response([], $this->otherMailboxStatus);
            }
            if (str_ends_with($url, '/sendMail')) {
                return Http::response('', 202);
            }

            return Http::response([], 500);
        });
    }

    /** The tests run the queue synchronously: one request to connect runs the sign-ins, the setup and the check. */
    private function setUpThroughTheQueue(): void
    {
        $this->owner();
        $this->postJson('/api/microsoft/connect', ['mailbox' => 'Dashboard@Dashboard.example'])->assertStatus(202);
    }

    private function halfMadeConnection(string $stage): MicrosoftConnection
    {
        return MicrosoftConnection::query()->create([
            'tenant_id' => '00000000-0000-4000-8000-000000000001', 'client_id' => 'client-1', 'app_object_id' => 'app-object', 'service_principal_id' => 'sp-object', 'client_secret' => 'the-secret',
            'mailbox' => self::MAILBOX, 'admin_address' => 'admin@dashboard.example', 'stage' => $stage,
        ]);
    }

    public function test_only_the_owner_reaches_the_koppeling(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();

        $this->actingAs($member)->getJson('/api/microsoft')->assertForbidden();
        $this->postJson('/api/microsoft/connect', ['mailbox' => self::MAILBOX])->assertForbidden();
    }

    public function test_connecting_needs_a_recent_password_confirmation(): void
    {
        Queue::fake();
        $this->owner(false);

        $this->postJson('/api/microsoft/connect', ['mailbox' => self::MAILBOX])->assertStatus(423);
        $this->deleteJson('/api/microsoft')->assertStatus(423);
        Queue::assertNothingPushed();
    }

    public function test_the_mailbox_must_be_a_plain_address(): void
    {
        Queue::fake();
        $this->owner();

        $this->postJson('/api/microsoft/connect', ['mailbox' => 'geen adres'])->assertUnprocessable()->assertJsonValidationErrors('mailbox');
        $this->postJson('/api/microsoft/connect', ['mailbox' => "x'@dashboard.example"])->assertUnprocessable()->assertJsonValidationErrors('mailbox');
        Queue::assertNothingPushed();
    }

    public function test_connect_queues_the_sign_in_and_the_status_shows_the_code_only_after_it_is_known(): void
    {
        Queue::fake();
        $this->owner();

        $this->postJson('/api/microsoft/connect', ['mailbox' => 'Dashboard@Dashboard.example'])
            ->assertStatus(202)
            ->assertJsonPath('data.flow.step', 'graph_login')
            ->assertJsonPath('data.flow.user_code', null);
        Queue::assertPushed(StartMicrosoftLoginJob::class, fn (StartMicrosoftLoginJob $job) => $job->mailbox === self::MAILBOX);
        // A second start while the first is waiting is refused.
        $this->postJson('/api/microsoft/connect', ['mailbox' => self::MAILBOX])->assertUnprocessable();
    }

    public function test_the_whole_setup_makes_the_app_the_mailbox_and_the_scope_and_activates_the_connection(): void
    {
        $this->fakeMicrosoft();
        $this->setUpThroughTheQueue();

        $connection = MicrosoftConnection::query()->firstOrFail();
        $this->assertSame(MicrosoftConnection::STAGE_VERIFIED, $connection->stage);
        $this->assertSame('client-1', $connection->client_id);
        $this->assertSame('00000000-0000-4000-8000-000000000001', $connection->tenant_id);
        $this->assertSame('the-secret', $connection->client_secret);
        $this->assertSame('admin@dashboard.example', $connection->admin_address);
        // The secret is encrypted in the table.
        $this->assertNotSame('the-secret', DB::table('microsoft_connections')->value('client_secret'));

        $cmdlets = array_column($this->exchangeCalls, 'cmdlet');
        $this->assertSame(['Get-Mailbox', 'New-Mailbox', 'New-ServicePrincipal', 'New-ManagementScope', 'Set-ManagementScope', 'New-ManagementRoleAssignment', 'New-ManagementRoleAssignment'], $cmdlets);
        $this->assertTrue($this->exchangeCalls[1]['parameters']['Shared']);
        $this->assertSame(self::MAILBOX, $this->exchangeCalls[1]['parameters']['PrimarySmtpAddress']);
        $this->assertSame("PrimarySmtpAddress -eq '".self::MAILBOX."'", $this->exchangeCalls[3]['parameters']['RecipientRestrictionFilter']);
        // An older scope is always pointed at this mailbox (reconnecting with another mailbox).
        $this->assertSame("PrimarySmtpAddress -eq '".self::MAILBOX."'", $this->exchangeCalls[4]['parameters']['RecipientRestrictionFilter']);
        $this->assertSame(['Application Mail.Send', 'Application Mail.ReadWrite'], [$this->exchangeCalls[5]['parameters']['Role'], $this->exchangeCalls[6]['parameters']['Role']]);
        $this->assertSame('Dashboard mailbox', $this->exchangeCalls[6]['parameters']['CustomResourceScope']);
        // The app got no Graph permissions of its own: no role assignment call to Graph was made.
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'appRoleAssignedTo'));
        $this->assertNull(MicrosoftFlow::current()['step']);
        $this->assertNull(MicrosoftFlow::current()['error']);
    }

    public function test_an_existing_mailbox_is_reused(): void
    {
        $this->mailboxExists = true;
        $this->fakeMicrosoft();
        $this->setUpThroughTheQueue();

        $this->assertNotContains('New-Mailbox', array_column($this->exchangeCalls, 'cmdlet'));
        $this->assertSame(MicrosoftConnection::STAGE_VERIFIED, MicrosoftConnection::query()->value('stage'));
    }

    public function test_a_scope_that_reaches_other_mailboxes_is_never_activated(): void
    {
        $this->otherMailboxStatus = 200;
        $this->fakeMicrosoft();
        $this->setUpThroughTheQueue();

        $connection = MicrosoftConnection::query()->firstOrFail();
        $this->assertSame(MicrosoftConnection::STAGE_MAILBOX, $connection->stage);
        $this->assertSame('scope_too_wide', $connection->error);
        $this->assertSame('scope_too_wide', MicrosoftFlow::current()['error']);
        $this->assertNull(MicrosoftConnection::verifiedMailbox());
    }

    public function test_an_unreachable_mailbox_is_retried_and_then_reported(): void
    {
        $this->mailboxStatus = 403;
        $this->fakeMicrosoft();
        $this->halfMadeConnection(MicrosoftConnection::STAGE_MAILBOX);
        Queue::fake();

        app()->call([new VerifyMicrosoftConnectionJob(null, 1), 'handle']);
        Queue::assertPushed(VerifyMicrosoftConnectionJob::class, fn (VerifyMicrosoftConnectionJob $job) => $job->attempt === 2);
        $this->assertNull(MicrosoftConnection::query()->value('error'));

        app()->call([new VerifyMicrosoftConnectionJob(null, 12), 'handle']);
        $this->assertSame('verify_pending', MicrosoftConnection::query()->value('error'));
        $this->assertSame(MicrosoftConnection::STAGE_MAILBOX, MicrosoftConnection::query()->value('stage'));
        $this->assertSame('verify_pending', MicrosoftFlow::current()['error']);
    }

    public function test_a_declined_sign_in_is_reported_and_can_be_started_again(): void
    {
        Http::fake([
            '*/devicecode' => Http::response(['device_code' => 'dev', 'user_code' => 'ABCD-1234', 'verification_uri' => 'https://microsoft.com/devicelogin', 'expires_in' => 900, 'interval' => 5]),
            '*/token' => Http::response(['error' => 'authorization_declined', 'error_description' => 'nee'], 400),
        ]);
        Queue::fake();
        $this->owner();
        $this->postJson('/api/microsoft/connect', ['mailbox' => self::MAILBOX])->assertStatus(202);
        app()->call([new StartMicrosoftLoginJob(MicrosoftFlow::GRAPH_LOGIN, self::MAILBOX), 'handle']);
        $this->getJson('/api/microsoft')->assertJsonPath('data.flow.user_code', 'ABCD-1234')->assertJsonMissingPath('data.flow.device_code');

        app()->call([new PollMicrosoftLoginJob, 'handle']);

        $this->getJson('/api/microsoft')->assertJsonPath('data.flow.step', null)->assertJsonPath('data.flow.error', 'login_declined');
        $this->postJson('/api/microsoft/connect', ['mailbox' => self::MAILBOX])->assertStatus(202);
    }

    public function test_waiting_for_the_sign_in_polls_again(): void
    {
        Http::fake([
            '*/devicecode' => Http::response(['device_code' => 'dev', 'user_code' => 'ABCD-1234', 'verification_uri' => 'https://microsoft.com/devicelogin', 'expires_in' => 900, 'interval' => 5]),
            '*/token' => Http::response(['error' => 'authorization_pending'], 400),
        ]);
        Queue::fake();
        $this->owner();
        $this->postJson('/api/microsoft/connect', ['mailbox' => self::MAILBOX]);
        app()->call([new StartMicrosoftLoginJob(MicrosoftFlow::GRAPH_LOGIN, self::MAILBOX), 'handle']);

        app()->call([new PollMicrosoftLoginJob, 'handle']);

        Queue::assertPushed(PollMicrosoftLoginJob::class);
        $this->assertNull(MicrosoftFlow::current()['error']);
    }

    public function test_a_mailbox_that_exchange_refuses_stops_with_the_reason(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_ends_with($url, '/devicecode')) {
                return Http::response(['device_code' => 'dev', 'user_code' => 'ABCD-1234', 'expires_in' => 900, 'interval' => 5]);
            }
            if (str_contains($url, 'organizations/oauth2/v2.0/token')) {
                return Http::response(['access_token' => 'admin']);
            }
            if (str_contains($url, '/adminapi/')) {
                return Http::response(['error' => ['code' => 'Forbidden', 'message' => 'Niet toegestaan']], 403);
            }

            return Http::response([], 500);
        });
        Queue::fake();
        $this->owner();
        $this->halfMadeConnection(MicrosoftConnection::STAGE_GRAPH);
        $this->postJson('/api/microsoft/mailbox')->assertStatus(202);
        app()->call([new StartMicrosoftLoginJob(MicrosoftFlow::EXCHANGE_LOGIN, self::MAILBOX), 'handle']);

        app()->call([new PollMicrosoftLoginJob, 'handle']);

        $this->assertSame('exchange_denied', MicrosoftFlow::current()['error']);
    }

    public function test_the_real_exchange_reason_is_shown_not_the_generic_message(): void
    {
        $this->scopeError = ['error' => ['code' => 'BadRequest', 'message' => 'Error executing cmdlet', 'details' => [['message' => "Run Enable-OrganizationCustomization first.\nMore lines"]]]];
        $this->fakeMicrosoft();
        $this->setUpThroughTheQueue();

        $flow = MicrosoftFlow::current();
        $this->assertSame('exchange_failed', $flow['error']);
        $this->assertStringContainsString('New-ManagementScope: ', (string) $flow['detail']);
        $this->assertStringContainsString('Enable-OrganizationCustomization', (string) $flow['detail']);
        $this->assertStringNotContainsString('More lines', (string) $flow['detail']);
    }

    public function test_a_scope_that_exists_already_according_to_the_details_is_tolerated(): void
    {
        $this->scopeError = ['error' => ['code' => 'BadRequest', 'message' => 'Error executing cmdlet', 'details' => [['message' => "The management scope 'Dashboard mailbox' already exists."]]]];
        $this->fakeMicrosoft();
        $this->setUpThroughTheQueue();

        $this->assertSame(MicrosoftConnection::STAGE_VERIFIED, MicrosoftConnection::query()->firstOrFail()->stage);
    }

    public function test_status_never_contains_the_secret_and_disconnect_forgets_it(): void
    {
        $this->fakeMicrosoft();
        $this->setUpThroughTheQueue();

        $this->getJson('/api/microsoft')->assertOk()
            ->assertJsonPath('data.connection.stage', 'verified')
            ->assertJsonMissingPath('data.connection.client_secret');
        $this->assertStringNotContainsString('the-secret', (string) $this->getJson('/api/microsoft')->getContent());

        $this->deleteJson('/api/microsoft')->assertOk()->assertJsonPath('data.connection', null);
        $this->assertSame(0, MicrosoftConnection::query()->count());
    }

    public function test_mail_goes_out_from_the_verified_mailbox_with_its_own_secret_and_falls_back_to_the_environment(): void
    {
        config(['mail.default' => 'graph', 'mail.from.address' => 'env@example.test',
            'services.microsoft_graph.tenant_id' => 'tenant-env', 'services.microsoft_graph.client_id' => 'client-env', 'services.microsoft_graph.client_secret' => 'secret-env']);
        $this->app->forgetInstance(GraphTokenProvider::class);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);

        Mail::to('eigenaar@example.test')->send(new TestMail);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.microsoft.com/v1.0/users/env%40example.test/sendMail');

        MicrosoftConnection::query()->create([
            'tenant_id' => '00000000-0000-4000-8000-000000000001', 'client_id' => 'client-1', 'app_object_id' => 'o', 'service_principal_id' => 's', 'client_secret' => 'secret-1',
            'mailbox' => self::MAILBOX, 'admin_address' => 'admin@dashboard.example', 'stage' => MicrosoftConnection::STAGE_VERIFIED,
        ]);
        $this->app->forgetInstance(GraphTokenProvider::class);
        Mail::to('eigenaar@example.test')->send(new TestMail);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/00000000-0000-4000-8000-000000000001/oauth2/v2.0/token') && $r['client_id'] === 'client-1' && $r['client_secret'] === 'secret-1');
        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.microsoft.com/v1.0/users/'.rawurlencode(self::MAILBOX).'/sendMail');
    }
}
