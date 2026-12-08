<?php

namespace Tests\Feature\Domains\Mcp;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Instellingen → AI-koppeling (ADR 0025): the owner sees which AI apps can reach /mcp and revokes one of them.
 */
final class ConnectedClientsTest extends TestCase
{
    use RefreshDatabase;

    private const array SPA = ['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'];

    protected function setUp(): void
    {
        parent::setUp();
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

    private function client(string $name, string $redirect = 'https://claude.ai/api/mcp/auth_callback', bool $revoked = false): string
    {
        $id = (string) Str::uuid();
        DB::table('oauth_clients')->insert([
            'id' => $id, 'name' => $name, 'redirect_uris' => json_encode([$redirect]), 'grant_types' => json_encode(['authorization_code', 'refresh_token']),
            'revoked' => $revoked, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
        ]);

        return $id;
    }

    /** One access token, optionally expired or revoked, with a refresh token that is still valid or not. */
    private function token(string $userId, string $clientId, string $createdAt, bool $accessActive = true, bool $refreshActive = true): string
    {
        $id = Str::random(80);
        DB::table('oauth_access_tokens')->insert([
            'id' => $id, 'user_id' => $userId, 'client_id' => $clientId, 'revoked' => false,
            'created_at' => $createdAt, 'updated_at' => $createdAt,
            'expires_at' => $accessActive ? now()->addHour() : now()->subMinute(),
        ]);
        DB::table('oauth_refresh_tokens')->insert([
            'id' => Str::random(80), 'access_token_id' => $id, 'revoked' => ! $refreshActive, 'expires_at' => now()->addDays(30),
        ]);

        return $id;
    }

    public function test_lists_only_clients_that_still_work_for_this_owner(): void
    {
        $owner = $this->owner();
        $other = User::factory()->create();
        $claude = $this->client('Claude');
        $this->token($owner->id, $claude, '2026-12-01T10:00:00Z', accessActive: false);
        $this->token($owner->id, $claude, '2026-12-06T09:00:00Z');
        // Only an expired access token and a revoked refresh token: no longer connected.
        $gone = $this->client('Oud');
        $this->token($owner->id, $gone, '2026-12-02T10:00:00Z', accessActive: false, refreshActive: false);
        // Someone else's grant and a revoked client stay out of view.
        $this->token($other->id, $this->client('Ander'), '2026-12-05T10:00:00Z');
        $this->token($owner->id, $this->client('Ingetrokken', revoked: true), '2026-12-05T10:00:00Z');

        $this->getJson('/api/mcp/clients')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $claude)
            ->assertJsonPath('data.0.name', 'Claude')
            ->assertJsonPath('data.0.redirect_host', 'claude.ai')
            ->assertJsonPath('data.0.connected_at', '2026-12-01T10:00:00Z')
            ->assertJsonPath('data.0.last_token_at', '2026-12-06T09:00:00Z');
    }

    public function test_revoking_ends_every_grant_of_that_client_and_is_audited(): void
    {
        $owner = $this->owner();
        $claude = $this->client('Claude');
        $kept = $this->client('Ander');
        $token = $this->token($owner->id, $claude, '2026-12-06T09:00:00Z');
        $other = $this->token($owner->id, $kept, '2026-12-06T09:00:00Z');
        DB::table('oauth_auth_codes')->insert(['id' => Str::random(80), 'user_id' => $owner->id, 'client_id' => $claude, 'revoked' => false, 'expires_at' => now()->addMinutes(5)]);
        DB::table('oauth_auth_codes')->insert(['id' => Str::random(80), 'user_id' => $owner->id, 'client_id' => $kept, 'revoked' => false, 'expires_at' => now()->addMinutes(5)]);

        $this->deleteJson("/api/mcp/clients/{$claude}")->assertNoContent();

        $this->assertTrue((bool) DB::table('oauth_access_tokens')->where('id', $token)->value('revoked'));
        $this->assertTrue((bool) DB::table('oauth_refresh_tokens')->where('access_token_id', $token)->value('revoked'));
        $this->assertSame(0, DB::table('oauth_auth_codes')->where('client_id', $claude)->count());
        $this->assertSame(1, DB::table('oauth_auth_codes')->where('client_id', $kept)->count());
        $this->assertFalse((bool) DB::table('oauth_access_tokens')->where('id', $other)->value('revoked'));
        $this->assertDatabaseHas('audit_log', ['event' => 'mcp.client_revoked', 'user_id' => $owner->id]);
        $this->getJson('/api/mcp/clients')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $kept);

        // Revoking again finds no working grant: 404 and no second audit entry.
        $this->deleteJson("/api/mcp/clients/{$claude}")->assertNotFound();
        $this->assertSame(1, DB::table('audit_log')->where('event', 'mcp.client_revoked')->count());
    }

    public function test_client_with_only_a_valid_refresh_token_is_listed_and_revocable(): void
    {
        $owner = $this->owner();
        $claude = $this->client('Claude');
        $token = $this->token($owner->id, $claude, '2026-12-06T09:00:00Z', accessActive: false);

        $this->getJson('/api/mcp/clients')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $claude);

        $this->deleteJson("/api/mcp/clients/{$claude}")->assertNoContent();

        $this->assertTrue((bool) DB::table('oauth_refresh_tokens')->where('access_token_id', $token)->value('revoked'));
        $this->getJson('/api/mcp/clients')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_revoking_needs_a_recent_password_confirmation(): void
    {
        $owner = $this->owner(confirmed: false);
        $claude = $this->client('Claude');
        $this->token($owner->id, $claude, '2026-12-06T09:00:00Z');

        $this->deleteJson("/api/mcp/clients/{$claude}")->assertStatus(423);
        $this->assertSame(0, DB::table('oauth_access_tokens')->where('revoked', true)->count());
    }

    public function test_someone_elses_or_unknown_client_is_404(): void
    {
        $this->owner();
        $other = User::factory()->create();
        $theirs = $this->client('Ander');
        $this->token($other->id, $theirs, '2026-12-06T09:00:00Z');

        $this->deleteJson("/api/mcp/clients/{$theirs}")->assertNotFound();
        $this->deleteJson('/api/mcp/clients/'.Str::uuid())->assertNotFound();
        $this->deleteJson('/api/mcp/clients/geen-uuid')->assertNotFound();
        $this->assertSame(0, DB::table('oauth_access_tokens')->where('revoked', true)->count());
    }

    public function test_guest_and_owner_without_two_factor_are_refused(): void
    {
        $id = (string) Str::uuid();
        $this->getJson('/api/mcp/clients')->assertUnauthorized();
        $this->deleteJson("/api/mcp/clients/{$id}")->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/mcp/clients')->assertForbidden();
        $this->deleteJson("/api/mcp/clients/{$id}")->assertForbidden();
    }
}
