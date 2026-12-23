<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\Audit\AuditEntry;
use App\Domains\Mcp\BuilderTokens\BuilderToken;
use App\Domains\Mcp\BuilderTokens\BuilderTokens;
use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Reports\CreateRequestTool;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Report\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Domains\Report\ReportArguments;
use Tests\TestCase;

/**
 * Builder tokens (ADR 0034): the owner creates a long-lived /mcp token for a builder account under Instellingen →
 * Koppelingen; the builder's Claude uses it as a bearer token next to the OAuth connector.
 */
final class BuilderTokenTest extends TestCase
{
    use PassportTestKeys;
    use RefreshDatabase;

    private User $owner;

    private User $builder;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassportKeys();
        $this->owner = User::factory()->withTwoFactor()->create(['name' => 'Eigenaar']);
        // A builder that never signed in: no password of its own in use and no 2FA. The token is its only credential.
        $this->builder = User::factory()->builder()->create(['name' => 'Webshop-bouwer']);
        $this->project = Project::query()->create(['name' => 'Webshop', 'status' => 'active']);
        app(ProjectMembers::class)->sync($this->builder->id, [$this->project->id]);
    }

    /** As the owner in the SPA, with a fresh password confirmation unless said otherwise. */
    private function asOwner(bool $confirmed = true): self
    {
        // A request to /mcp switched the default guard to api (auth:api does that): back to the SPA's guard.
        $this->app['auth']->shouldUse('web');
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'])->actingAs($this->owner);

        return $confirmed ? $this->withSession(['auth.password_confirmed_at' => time()]) : $this;
    }

    /** @return array{id: string, token: string} */
    private function createToken(?string $expiresAt = null): array
    {
        $response = $this->asOwner()->postJson('/api/builder-tokens', [
            'user_id' => $this->builder->id, 'name' => 'Geplande meldingentaak', 'expires_at' => $expiresAt,
        ])->assertCreated();
        $token = $response->json('token');
        $id = $response->json('data.id');
        $this->assertIsString($token);
        $this->assertIsString($id);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return ['id' => $id, 'token' => $token];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return TestResponse<JsonResponse>
     */
    private function rpc(string $token, string $method, array $params = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json, text/event-stream',
            'MCP-Protocol-Version' => '2025-06-18',
        ]);
    }

    public function test_creating_needs_a_password_confirmation(): void
    {
        $this->asOwner(confirmed: false)->postJson('/api/builder-tokens', ['user_id' => $this->builder->id, 'name' => 'X'])->assertStatus(423);
    }

    public function test_guests_get_401(): void
    {
        $this->getJson('/api/builder-tokens')->assertUnauthorized();
        $this->deleteJson('/api/builder-tokens/00000000-0000-4000-8000-000000000000')->assertUnauthorized();
    }

    public function test_members_and_builders_get_403(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'])->actingAs($member)
            ->getJson('/api/builder-tokens')->assertForbidden()->assertJsonPath('code', 'owner_only');
    }

    public function test_builders_cannot_manage_tokens(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'])->actingAs($builder)
            ->getJson('/api/builder-tokens')->assertForbidden()->assertJsonPath('code', 'owner_only');
    }

    public function test_owner_creates_a_token_that_is_shown_once_and_stored_as_hash(): void
    {
        $response = $this->asOwner()->postJson('/api/builder-tokens', [
            'user_id' => $this->builder->id, 'name' => '  Geplande taak  ',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Geplande taak')
            ->assertJsonPath('data.user_name', 'Webshop-bouwer')
            ->assertJsonPath('data.expires_at', null)
            ->assertJsonPath('data.active', true)
            ->assertJsonPath('mcp_url', url('/mcp'));

        $plain = $response->json('token');
        $this->assertIsString($plain);
        $this->assertStringStartsWith(BuilderTokens::PREFIX, $plain);
        $stored = BuilderToken::query()->sole();
        $this->assertSame(hash('sha256', $plain), $stored->token_hash);
        $this->assertSame(substr($plain, -4), $stored->hint);
        $this->assertTrue(AuditEntry::query()->where('event', 'mcp.builder_token_created')->where('user_id', $this->owner->id)->exists());

        // The list never contains the token or its hash.
        $list = $this->asOwner()->getJson('/api/builder-tokens')->assertOk()->assertJsonCount(1, 'data');
        $this->assertStringNotContainsString($plain, (string) $list->getContent());
        $this->assertStringNotContainsString($stored->token_hash, (string) $list->getContent());
    }

    public function test_only_an_active_builder_can_get_a_token(): void
    {
        $member = User::factory()->member()->create();
        $blocked = User::factory()->builder()->create(['blocked_at' => now()]);
        foreach ([$member->id, $blocked->id, $this->owner->id] as $userId) {
            $this->asOwner()->postJson('/api/builder-tokens', ['user_id' => $userId, 'name' => 'X'])
                ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        }
        $this->asOwner()->postJson('/api/builder-tokens', ['user_id' => $this->builder->id, 'name' => 'X', 'expires_at' => '2020-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('expires_at');
    }

    public function test_the_number_of_active_tokens_per_builder_is_capped(): void
    {
        for ($i = 0; $i < BuilderTokens::MAX_ACTIVE_PER_USER; $i++) {
            $this->asOwner()->postJson('/api/builder-tokens', ['user_id' => $this->builder->id, 'name' => "T{$i}"])->assertCreated();
        }
        $this->asOwner()->postJson('/api/builder-tokens', ['user_id' => $this->builder->id, 'name' => 'Te veel'])
            ->assertStatus(409)->assertJsonPath('code', 'limit');
    }

    public function test_builder_token_reaches_mcp_with_only_the_builder_tools_and_without_2fa(): void
    {
        $token = $this->createToken()['token'];

        $tools = $this->rpc($token, 'tools/list')->assertOk()->json('result.tools');
        $this->assertIsArray($tools);
        $names = array_column($tools, 'name');
        sort($names);
        $this->assertSame([
            'add-attachment', 'approve-request', 'comment-request', 'comment-task', 'get-repo-context', 'get-request', 'get-skill', 'get-task', 'link-pr', 'link-task-pr',
            'list-open-requests', 'list-tasks', 'search-repo', 'set-request-status', 'set-task-status',
        ], $names);
        $this->assertNotNull(BuilderToken::query()->sole()->last_used_at);
    }

    public function test_actions_are_audited_under_the_builder(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => 'Webshop', 'type' => 'bug', 'title' => 'Knop werkt niet',
            'description' => 'Na opslaan gebeurt er niets.', 'priority' => 'hoog', 'device' => 'telefoon',
        ]))->assertOk()->assertHasNoErrors();
        $report = Report::query()->select(Report::COLUMNS)->sole();
        $created = $this->createToken();

        $this->rpc($created['token'], 'tools/call', ['name' => 'comment-request', 'arguments' => ['request' => $report->code, 'comment' => 'Ik pak het op.']])
            ->assertOk()->assertJsonPath('result.isError', false);

        $entry = AuditEntry::query()->where('event', 'mcp.report_commented')->sole();
        $this->assertSame($this->builder->id, $entry->user_id);
        $this->assertSame('builder-token:'.$created['id'], $entry->context['client'] ?? null);
    }

    /** The approval of a test is a release gate (ADR 0074, 0094): with the setting off a builder token has no way to record one. */
    public function test_a_builder_token_cannot_record_an_approval_with_the_setting_off(): void
    {
        DashboardServer::actingAs($this->owner)->tool(CreateRequestTool::class, ReportArguments::filled([
            'project' => 'Webshop', 'type' => 'bug', 'title' => 'Knop werkt niet',
            'description' => 'Na opslaan gebeurt er niets.', 'priority' => 'hoog', 'device' => 'telefoon',
        ]))->assertOk()->assertHasNoErrors();
        $report = Report::query()->select(Report::COLUMNS)->sole();
        $token = $this->createToken()['token'];
        $call = fn (array $arguments): TestResponse => $this->rpc($token, 'tools/call', [
            'name' => 'set-request-status', 'arguments' => ['request' => $report->code, ...$arguments],
        ]);

        $call(['status' => 'building'])->assertOk()->assertJsonPath('result.isError', false);
        // Extra fields do not slip an approval in with the status.
        $call(['status' => 'testing', 'test_instructions' => 'Sla op en kijk.', 'approved_by' => $this->owner->id, 'approved_at' => '2026-12-22T09:00:00Z', 'approval' => 'approved'])
            ->assertOk()->assertJsonPath('result.isError', false);
        $call(['status' => 'approved'])->assertOk()->assertJsonPath('result.isError', true);

        $this->rpc($token, 'tools/call', ['name' => 'approve-request', 'arguments' => [
            'request' => $report->code, 'test_report' => str_repeat('Getest op de testomgeving. ', 3), 'not_tested' => 'nothing',
        ]])->assertOk()->assertJsonPath('result.isError', true);

        // The route of the buttons does not take the token.
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->flushHeaders()->postJson("/api/reports/{$report->id}/verdict", ['verdict' => 'approve', 'round' => 1], ['Authorization' => 'Bearer '.$token])
            ->assertUnauthorized();

        $after = Report::query()->select(Report::COLUMNS)->findOrFail($report->id);
        $this->assertSame('testing', $after->status->value);
        $this->assertNull($after->approved_by);
        $this->assertNull($after->approved_at);
    }

    public function test_unknown_revoked_and_expired_tokens_are_refused(): void
    {
        $this->rpc(BuilderTokens::PREFIX.'onbekend', 'ping')->assertUnauthorized()->assertJsonPath('code', 'invalid_token');

        $created = $this->createToken();
        $this->asOwner()->deleteJson("/api/builder-tokens/{$created['id']}")->assertNoContent();
        $this->assertTrue(AuditEntry::query()->where('event', 'mcp.builder_token_revoked')->exists());
        $this->rpc($created['token'], 'ping')->assertUnauthorized();
        // Revoking twice is a 404, not a second audit entry.
        $this->asOwner()->deleteJson("/api/builder-tokens/{$created['id']}")->assertNotFound();

        $expiring = $this->createToken(now()->addDays(2)->toDateString());
        $this->rpc($expiring['token'], 'ping')->assertOk();
        $this->travel(3)->days();
        $this->rpc($expiring['token'], 'ping')->assertUnauthorized();
    }

    public function test_token_stops_when_the_builder_is_blocked_or_changes_role(): void
    {
        $token = $this->createToken()['token'];
        $this->builder->forceFill(['role' => 'member'])->save();
        $this->rpc($token, 'ping')->assertUnauthorized();

        $this->builder->forceFill(['role' => 'builder'])->save();
        $this->rpc($token, 'ping')->assertOk();

        $this->asOwner()->postJson("/api/users/{$this->builder->id}/block")->assertOk();
        $this->builder->forceFill(['blocked_at' => null])->save();
        // Blocking revoked the token for good: unblocking does not bring it back.
        $this->rpc($token, 'ping')->assertUnauthorized();
    }

    public function test_a_builder_token_does_not_open_the_spa_api(): void
    {
        $token = $this->createToken()['token'];
        $this->app['auth']->forgetGuards();

        $this->flushHeaders()->getJson('/api/projects', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }
}
