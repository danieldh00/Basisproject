<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\Mcp\OAuthGrants;
use App\Domains\Project\Project;
use App\Domains\Report\Reports;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The OAuth 2.1 flow claude.ai runs (ADR 0019): metadata, dynamic registration, authorize with PKCE via the SPA
 * consent screen, token, and calls to /mcp with the bearer token.
 */
final class McpOAuthTest extends TestCase
{
    use PassportTestKeys;
    use RefreshDatabase;

    private const string CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassportKeys();
    }

    /** @return TestResponse<JsonResponse> */
    private function register(string $redirect = self::CALLBACK): TestResponse
    {
        return $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$redirect]]);
    }

    /**
     * Runs the whole browser part as the signed-in owner and returns the access token.
     */
    private function connect(User $owner): string
    {
        $clientId = $this->register()->assertCreated()->json('client_id');
        $this->assertIsString($clientId);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $this->actingAs($owner, 'web');
        $this->get('/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => self::CALLBACK,
            'scope' => 'mcp:use', 'state' => 'st4te', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        ]))->assertRedirect('/koppelen');

        $pending = $this->getJson('/api/oauth/pending', ['Referer' => 'http://localhost/koppelen'])->assertOk()
            ->assertJsonPath('data.client_name', 'Claude')
            ->assertJsonPath('data.redirect_host', 'claude.ai')
            ->assertJsonPath('data.scopes.0.id', 'mcp:use');
        $authToken = $pending->json('data.auth_token');
        $this->assertIsString($authToken);

        $location = (string) $this->post('/oauth/authorize', ['auth_token' => $authToken])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('st4te', $query['state'] ?? null);
        // Passport consumed the auth token: the request no longer counts as pending.
        $this->getJson('/api/oauth/pending', ['Referer' => 'http://localhost/koppelen'])->assertNotFound();

        $token = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $clientId, 'redirect_uri' => self::CALLBACK,
            'code' => $query['code'] ?? '', 'code_verifier' => $verifier,
        ])->assertOk()->assertJsonStructure(['access_token', 'refresh_token', 'expires_in'])->json('access_token');
        $this->assertIsString($token);
        $this->app['auth']->forgetGuards();

        return $token;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return TestResponse<JsonResponse>
     */
    private function rpc(string $token, string $method, array $params = []): TestResponse
    {
        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json, text/event-stream',
            'MCP-Protocol-Version' => '2025-06-18',
        ]);
    }

    public function test_metadata_points_to_this_app(): void
    {
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
            ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
            ->assertJsonPath('token_endpoint', url('/oauth/token'))
            ->assertJsonPath('registration_endpoint', url('/oauth/register'))
            ->assertJsonPath('code_challenge_methods_supported', ['S256']);
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('resource', url('/mcp'));
    }

    public function test_mcp_without_token_asks_for_oauth(): void
    {
        $response = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
        $this->assertStringContainsString('resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp'), (string) $response->headers->get('WWW-Authenticate'));
    }

    public function test_registration_only_accepts_claude_redirects(): void
    {
        $this->register()->assertCreated()->assertJsonPath('token_endpoint_auth_method', 'none');
        $this->register('https://claude.com/api/mcp/auth_callback')->assertCreated();
        $this->register('https://evil.example/callback')->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
        $this->register('https://claude.ai.evil.example/cb')->assertStatus(400);
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->register()->assertCreated();
        }
        $this->register()->assertStatus(429);
    }

    public function test_full_flow_reads_and_writes_through_mcp(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $project = Project::query()->create(['name' => 'Koppeltest', 'status' => 'active']);
        $token = $this->connect($owner);

        $this->rpc($token, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']])
            ->assertOk()->assertJsonPath('result.serverInfo.name', 'Dashboard');
        $this->rpc($token, 'tools/call', ['name' => 'list-projects', 'arguments' => (object) []])
            ->assertOk()->assertSee('Koppeltest');
        $this->rpc($token, 'tools/call', ['name' => 'add-task', 'arguments' => ['project' => Project::findForApi($project->id)->code, 'title' => 'Via Claude']])
            ->assertOk()->assertJsonPath('result.isError', false);
        $this->assertDatabaseHas('project_tasks', ['project_id' => $project->id, 'title' => 'Via Claude']);
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.task_added', 'user_id' => $owner->id]);

        // Emergency brake / password change: the token dies.
        $this->assertSame(1, app(OAuthGrants::class)->revokeAll($owner->id));
        $this->app['auth']->forgetGuards();
        $this->rpc($token, 'tools/call', ['name' => 'list-projects', 'arguments' => (object) []])->assertUnauthorized();
        $this->assertSame(0, DB::table('oauth_refresh_tokens')->where('revoked', false)->count());
    }

    public function test_a_comment_through_mcp_is_marked_as_via_claude(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $project = Project::query()->create(['name' => 'Meldtest', 'status' => 'active']);
        $report = app(Reports::class)->create($owner, $project->id, [
            'type' => 'bug', 'priority' => 'normal', 'title' => 'Knop', 'body' => 'Werkt niet', 'page' => null, 'device' => null,
        ], []);
        $token = $this->connect($owner);

        $this->rpc($token, 'tools/call', ['name' => 'comment-request', 'arguments' => ['request' => $report->code, 'comment' => 'Welke knop?']])
            ->assertOk()->assertJsonPath('result.isError', false);
        $this->assertDatabaseHas('report_comments', ['report_id' => $report->id, 'body' => 'Welke knop?', 'via' => 'mcp']);

        // The same user in the dashboard (session, no OAuth token) writes "dashboard".
        // The MCP route switched the default guard to Passport; the dashboard uses the session guard.
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->actingAs($owner, 'web')->postJson("/api/reports/{$report->id}/comments", ['body' => 'De opslaanknop.'])->assertOk()
            ->assertJsonPath('data.comments.1.via', 'dashboard');
    }

    public function test_token_without_confirmed_two_factor_is_refused(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $token = $this->connect($owner);
        $owner->forceFill(['two_factor_confirmed_at' => null])->save();

        $this->rpc($token, 'ping')->assertForbidden()->assertJsonPath('code', 'two_factor_required');
    }

    public function test_member_connects_but_only_gets_the_report_tools(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        $token = $this->connect($member);

        $tools = $this->rpc($token, 'tools/list')->assertOk()->json('result.tools');
        $this->assertIsArray($tools);
        $names = array_column($tools, 'name');
        sort($names);
        $this->assertSame(['add-request-attachment', 'comment-request', 'create-request', 'get-request', 'get-skill', 'list-open-requests', 'update-request'], $names);
        // An owner tool is not even callable (JSON-RPC "tool not found").
        $this->rpc($token, 'tools/call', ['name' => 'list-projects', 'arguments' => (object) []])
            ->assertJsonPath('error.code', -32602);
    }

    public function test_builder_gets_only_the_builder_tools(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create();
        $token = $this->connect($builder);

        $tools = $this->rpc($token, 'tools/list')->assertOk()->json('result.tools');
        $this->assertIsArray($tools);
        $names = array_column($tools, 'name');
        sort($names);
        $this->assertSame([
            'add-attachment', 'approve-request', 'comment-request', 'comment-task', 'get-repo-context', 'get-request', 'get-skill', 'get-task', 'link-pr', 'link-task-pr',
            'list-open-requests', 'list-tasks', 'search-repo', 'set-request-status', 'set-task-status',
        ], $names);
    }

    /**
     * @return list<string>
     */
    private function skillNames(User $user): array
    {
        $skills = $this->rpc($this->connect($user), 'skills/list')->assertOk()->json('result.skills');
        $this->assertIsArray($skills);
        $names = [];
        foreach ($skills as $skill) {
            $this->assertIsArray($skill);
            $this->assertIsArray($skill['frontmatter'] ?? null);
            $this->assertIsString($skill['frontmatter']['name'] ?? null);
            $names[] = $skill['frontmatter']['name'];
        }
        sort($names);

        return $names;
    }

    public function test_owner_gets_all_skills(): void
    {
        $this->assertSame(['melding-bouwen', 'melding-maken', 'reactie-schrijven', 'recept-maken', 'wijn-toevoegen'], $this->skillNames(User::factory()->withTwoFactor()->create()));
    }

    public function test_member_only_gets_the_reporter_skills(): void
    {
        $this->assertSame(['melding-maken', 'reactie-schrijven'], $this->skillNames(User::factory()->member()->withTwoFactor()->create()));
    }

    public function test_builder_only_gets_the_builder_skills(): void
    {
        $this->assertSame(['melding-bouwen', 'reactie-schrijven'], $this->skillNames(User::factory()->builder()->withTwoFactor()->create()));
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<JsonResponse>
     */
    private function getSkill(string $token, array $arguments): TestResponse
    {
        return $this->rpc($token, 'tools/call', ['name' => 'get-skill', 'arguments' => (object) $arguments])->assertOk();
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     */
    private function textOf(TestResponse $response): string
    {
        $text = $response->json('result.content.0.text');
        $this->assertIsString($text);

        return $text;
    }

    public function test_get_skill_tool_serves_the_text_and_follows_the_role(): void
    {
        $token = $this->connect(User::factory()->member()->withTwoFactor()->create());

        $this->assertStringContainsString('Filing a request', $this->textOf($this->getSkill($token, ['skill' => 'melding-maken'])));
        // Without a name: all skills of the role in one answer (a member: no builder text).
        $all = $this->textOf($this->getSkill($token, []));
        $this->assertStringContainsString('# Writing a comment', $all);
        $this->assertStringNotContainsString('# Picking up requests and tasks', $all);
        // A member has no builder skill and no recipe skill: an error result, not the text.
        $this->getSkill($token, ['skill' => 'melding-bouwen'])->assertJsonPath('result.isError', true);
        $this->getSkill($token, ['skill' => 'recept-maken'])->assertJsonPath('result.isError', true);
        $this->assertStringNotContainsString('# Adding a recipe', $all);
    }

    public function test_get_skill_tool_serves_the_recipe_skill_to_the_owner(): void
    {
        $owner = $this->connect(User::factory()->withTwoFactor()->create());

        $this->assertStringContainsString('# Adding a recipe', $this->textOf($this->getSkill($owner, ['skill' => 'recept-maken'])));
    }

    public function test_skill_file_is_readable_and_matches_its_name(): void
    {
        $token = $this->connect(User::factory()->withTwoFactor()->create());
        $this->rpc($token, 'skills/get', ['uri' => 'skill://melding-maken/SKILL.md'])->assertOk()
            ->assertJsonPath('result.skill.frontmatter.name', 'melding-maken');
    }

    public function test_blocked_member_cannot_use_mcp(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        $token = $this->connect($member);
        $member->forceFill(['blocked_at' => now()])->save();

        $this->rpc($token, 'ping')->assertUnauthorized()->assertJsonPath('code', 'blocked');
    }

    public function test_guest_on_authorize_is_sent_to_the_spa_sign_in(): void
    {
        $this->get('/oauth/authorize?client_id=x&state=y')
            ->assertRedirect('/koppelen/start?'.http_build_query(['terug' => '/oauth/authorize?client_id=x&state=y']));
        // Coming back from our own page without a session would loop: stop with an error instead.
        $this->get('/oauth/authorize?client_id=x', ['Sec-Fetch-Site' => 'same-origin'])->assertUnauthorized()->assertJsonPath('code', 'authorize_failed');
    }

    public function test_owner_without_two_factor_cannot_authorize(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        $this->get('/oauth/authorize?client_id=x')->assertRedirect();
        $this->post('/oauth/authorize', ['auth_token' => 'x'])->assertForbidden();
    }

    public function test_pending_without_request_is_404_and_needs_sign_in(): void
    {
        $this->getJson('/api/oauth/pending')->assertUnauthorized();
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $this->getJson('/api/oauth/pending', ['Referer' => 'http://localhost/koppelen'])->assertNotFound()->assertJsonPath('code', 'no_pending');
    }

    public function test_prune_removes_clients_that_never_connected(): void
    {
        $this->register()->assertCreated();
        $this->travel(2)->days();
        $this->register()->assertCreated();

        $command = $this->artisan('mcp:prune-clients');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertSuccessful()->run();
        $this->assertSame(1, DB::table('oauth_clients')->count());
    }

    public function test_prune_keeps_a_client_that_was_connected_once_for_half_a_year(): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        $this->connect($owner);
        // Revoked, and the tokens themselves already purged.
        DB::table('oauth_access_tokens')->delete();
        DB::table('oauth_auth_codes')->delete();

        $this->travel(30)->days();
        $this->assertSame(0, Artisan::call('mcp:prune-clients'));
        $this->assertSame(1, DB::table('oauth_clients')->count());

        $this->travel(160)->days();
        $this->assertSame(0, Artisan::call('mcp:prune-clients'));
        $this->assertSame(0, DB::table('oauth_clients')->count());
    }
}
