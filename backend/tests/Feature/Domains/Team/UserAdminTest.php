<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Audit\AuditEntry;
use App\Domains\Mcp\BuilderTokens\BuilderTokens;
use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Domains\Auth\ConnectorTokenFixture;
use Tests\TestCase;

/**
 * The owner manages member accounts (ADR 0026).
 */
final class UserAdminTest extends TestCase
{
    use ConnectorTokenFixture;
    use RefreshDatabase;

    private User $owner;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create(['name' => 'Eigenaar']);
        $this->project = Project::query()->create(['name' => 'Project', 'status' => 'active']);
        // As the SPA: Sanctum only starts a session (needed by password.confirm) for a stateful origin.
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
        $this->actingAs($this->owner);
    }

    private function confirmed(): self
    {
        return $this->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_guests_get_401_on_every_user_route(): void
    {
        $member = User::factory()->member()->create();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/users')->assertUnauthorized();
        $this->postJson('/api/users', [])->assertUnauthorized();
        $this->patchJson("/api/users/{$member->id}", [])->assertUnauthorized();
        $this->postJson("/api/users/{$member->id}/invitation")->assertUnauthorized();
        $this->postJson("/api/users/{$member->id}/block")->assertUnauthorized();
        $this->deleteJson("/api/users/{$member->id}/block")->assertUnauthorized();
        $this->deleteJson("/api/users/{$member->id}/two-factor")->assertUnauthorized();
        $this->deleteJson("/api/users/{$member->id}")->assertUnauthorized();
    }

    public function test_creating_a_member_needs_a_password_confirmation(): void
    {
        $this->postJson('/api/users', ['name' => 'Compagnon', 'email' => 'c@example.com', 'role' => 'member', 'project_ids' => []])->assertStatus(423);
    }

    public function test_owner_creates_a_member_with_projects_and_an_invitation_link(): void
    {
        $response = $this->confirmed()->postJson('/api/users', [
            'name' => 'Compagnon', 'email' => ' C@Example.com ', 'role' => 'member', 'project_ids' => [$this->project->id],
        ])->assertCreated()
            ->assertJsonPath('data.email', 'c@example.com')
            ->assertJsonPath('data.role', 'member')
            ->assertJsonPath('data.two_factor_enabled', false)
            ->assertJsonPath('data.project_ids', [$this->project->id]);

        $link = $response->json('invitation_url');
        $this->assertIsString($link);
        $this->assertStringContainsString('/uitnodiging#', $link);
        $this->assertSame(1, DB::table('password_reset_tokens')->where('email', 'c@example.com')->count());
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_created')->where('user_id', $this->owner->id)->exists());
        $this->assertArrayNotHasKey('password', (array) $response->json('data'));
    }

    public function test_an_address_without_a_dot_in_the_domain_is_refused(): void
    {
        $this->confirmed()->postJson('/api/users', ['name' => 'Jan', 'email' => 'jan@gmail', 'role' => 'member', 'project_ids' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_email_must_be_unique_and_projects_must_exist(): void
    {
        $this->confirmed()->postJson('/api/users', ['name' => 'X', 'email' => $this->owner->email, 'role' => 'owner', 'project_ids' => ['00000000-0000-4000-8000-000000000000']])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'role', 'project_ids.0']);
    }

    public function test_owner_creates_a_builder_and_can_change_the_role(): void
    {
        $id = $this->confirmed()->postJson('/api/users', [
            'name' => 'Bouwer', 'email' => 'bouwer@example.com', 'role' => 'builder', 'project_ids' => [$this->project->id],
        ])->assertCreated()->assertJsonPath('data.role', 'builder')->json('data.id');
        $this->assertIsString($id);

        $this->confirmed()->patchJson("/api/users/{$id}", ['role' => 'member'])->assertOk()->assertJsonPath('data.role', 'member');
        $this->assertTrue(AuditEntry::query()->where('event', 'team.role_changed')->exists());
        $this->confirmed()->patchJson("/api/users/{$id}", ['role' => 'owner'])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_list_shows_owner_first_with_projects_per_member(): void
    {
        $member = User::factory()->member()->create(['name' => 'Aad']);
        app(ProjectMembers::class)->sync($member->id, [$this->project->id]);

        $this->getJson('/api/users')->assertOk()
            ->assertJsonPath('data.0.id', $this->owner->id)
            ->assertJsonPath('data.0.role', 'owner')
            ->assertJsonPath('data.1.project_ids', [$this->project->id]);
    }

    public function test_changing_projects_is_audited(): void
    {
        $member = User::factory()->member()->create();
        $second = Project::query()->create(['name' => 'Tweede', 'status' => 'active']);
        app(ProjectMembers::class)->sync($member->id, [$this->project->id]);

        $this->confirmed()->patchJson("/api/users/{$member->id}", ['project_ids' => [$second->id], 'name' => 'Nieuwe naam'])->assertOk()
            ->assertJsonPath('data.name', 'Nieuwe naam')
            ->assertJsonPath('data.project_ids', [$second->id]);
        $entry = AuditEntry::query()->where('event', 'team.projects_changed')->firstOrFail();
        $this->assertSame($second->id, $entry->context['added'] ?? null);
    }

    public function test_owner_marks_a_member_as_tester_of_shared_projects_only(): void
    {
        $member = User::factory()->member()->create();
        $other = Project::query()->create(['name' => 'Tweede', 'status' => 'active']);
        app(ProjectMembers::class)->sync($member->id, [$this->project->id]);

        $this->patchJson("/api/users/{$member->id}", ['tester_project_ids' => [$this->project->id]])->assertStatus(423);
        $this->confirmed()->patchJson("/api/users/{$member->id}", ['tester_project_ids' => [$this->project->id, $other->id]])->assertOk()
            ->assertJsonPath('data.tester_project_ids', [$this->project->id]);
        $entry = AuditEntry::query()->where('event', 'team.tester_changed')->firstOrFail();
        $this->assertSame($this->project->id, $entry->context['added'] ?? null);

        // A request without the field leaves the mark; taking the project away takes it along for good.
        $this->confirmed()->patchJson("/api/users/{$member->id}", ['name' => 'Tester'])->assertJsonPath('data.tester_project_ids', [$this->project->id]);
        $this->confirmed()->patchJson("/api/users/{$member->id}", ['project_ids' => []])->assertJsonPath('data.tester_project_ids', []);
        $this->confirmed()->patchJson("/api/users/{$member->id}", ['project_ids' => [$this->project->id]])->assertJsonPath('data.tester_project_ids', []);
    }

    public function test_a_builder_is_never_tester(): void
    {
        $id = $this->confirmed()->postJson('/api/users', [
            'name' => 'Lid', 'email' => 'lid@example.com', 'role' => 'member', 'project_ids' => [$this->project->id], 'tester_project_ids' => [$this->project->id],
        ])->assertCreated()->assertJsonPath('data.tester_project_ids', [$this->project->id])->json('data.id');
        $this->assertIsString($id);

        $this->confirmed()->patchJson("/api/users/{$id}", ['role' => 'builder', 'tester_project_ids' => [$this->project->id]])->assertOk()->assertJsonPath('data.tester_project_ids', []);
        $this->assertFalse(app(ProjectMembers::class)->isTester($id, $this->project->id));
        $this->confirmed()->patchJson("/api/users/{$id}", ['role' => 'member'])->assertOk()->assertJsonPath('data.tester_project_ids', []);
    }

    public function test_a_member_cannot_mark_a_tester(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        app(ProjectMembers::class)->sync($member->id, [$this->project->id]);

        $this->actingAs($member)->withSession(['auth.password_confirmed_at' => time()])
            ->patchJson("/api/users/{$member->id}", ['tester_project_ids' => [$this->project->id]])->assertForbidden();
        $this->assertFalse(app(ProjectMembers::class)->isTester($member->id, $this->project->id));
    }

    public function test_removing_a_project_takes_effect_at_once(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        app(ProjectMembers::class)->sync($member->id, [$this->project->id]);

        $this->confirmed()->patchJson("/api/users/{$member->id}", ['project_ids' => []])->assertOk();

        $this->actingAs($member)->getJson("/api/projects/{$this->project->id}/tasks")->assertNotFound();
    }

    public function test_blocking_ends_sessions_and_sign_in(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create(['email' => 'lid@example.com']);
        DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $member->id, 'payload' => '', 'last_activity' => time()]);
        $token = $this->createConnectorToken($member->id);

        $this->confirmed()->postJson("/api/users/{$member->id}/block")->assertOk()->assertJsonPath('data.blocked_at', fn ($value) => is_string($value));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $member->id)->count());
        $this->assertConnectorTokenRevoked($token);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => 'lid@example.com', 'password' => 'password'])->assertUnprocessable();
    }

    public function test_unblocking_restores_the_account(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create(['blocked_at' => now()]);

        $this->confirmed()->deleteJson("/api/users/{$member->id}/block")->assertOk()->assertJsonPath('data.blocked_at', null);
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_unblocked')->exists());
    }

    public function test_reset_two_factor_and_new_invitation(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();

        $this->confirmed()->deleteJson("/api/users/{$member->id}/two-factor")->assertOk()->assertJsonPath('data.two_factor_enabled', false);
        $this->confirmed()->postJson("/api/users/{$member->id}/invitation")->assertOk()->assertJsonStructure(['invitation_url']);
    }

    public function test_owner_account_is_not_a_target(): void
    {
        $this->confirmed()->postJson("/api/users/{$this->owner->id}/block")->assertNotFound();
        $this->confirmed()->patchJson("/api/users/{$this->owner->id}", ['name' => 'x'])->assertNotFound();
        $this->confirmed()->deleteJson("/api/users/{$this->owner->id}")->assertNotFound();
        $this->assertNull($this->owner->fresh()?->deleted_at);
    }

    public function test_deleting_needs_a_password_confirmation(): void
    {
        $member = User::factory()->member()->create();

        $this->deleteJson("/api/users/{$member->id}")->assertStatus(423);
        $this->assertNull($member->fresh()?->deleted_at);
    }

    public function test_members_cannot_delete_accounts(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        $other = User::factory()->member()->create();

        $this->actingAs($member)->withSession(['auth.password_confirmed_at' => time()])
            ->deleteJson("/api/users/{$other->id}")->assertForbidden()->assertJsonPath('code', 'owner_only');
    }

    public function test_deleting_revokes_everything_but_keeps_the_name_for_history(): void
    {
        $member = User::factory()->builder()->withTwoFactor()->create(['name' => 'AquaTech-bouwer', 'email' => 'bouwer@example.com']);
        app(ProjectMembers::class)->sync($member->id, [$this->project->id]);
        DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $member->id, 'payload' => '', 'last_activity' => time()]);
        $connector = $this->createConnectorToken($member->id);
        $builderToken = app(BuilderTokens::class)->create($member, 'Taak', null, $this->owner);
        $this->assertNotNull($builderToken);

        $this->confirmed()->deleteJson("/api/users/{$member->id}")->assertNoContent();

        $deleted = User::query()->findOrFail($member->id);
        $this->assertNotNull($deleted->deleted_at);
        $this->assertNotNull($deleted->blocked_at);
        $this->assertSame('AquaTech-bouwer', $deleted->name);
        $this->assertNotSame('bouwer@example.com', $deleted->email);
        $this->assertNull($deleted->two_factor_secret);
        $this->assertSame([], app(ProjectMembers::class)->projectIdsOf($member->id));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $member->id)->count());
        $this->assertConnectorTokenRevoked($connector);
        $this->assertNotNull($builderToken['token']->fresh()?->revoked_at);
        $this->assertTrue(AuditEntry::query()->where('event', 'team.user_deleted')->where('user_id', $this->owner->id)->exists());

        // Gone from the list and from every action; the address can be used for a new account.
        $this->confirmed()->getJson('/api/users')->assertOk()->assertJsonMissing(['id' => $member->id]);
        $this->confirmed()->deleteJson("/api/users/{$member->id}")->assertNotFound();
        $this->confirmed()->postJson("/api/users/{$member->id}/invitation")->assertNotFound();
        $this->confirmed()->postJson('/api/users', ['name' => 'Nieuw', 'email' => 'bouwer@example.com', 'role' => 'member', 'project_ids' => []])->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => 'bouwer@example.com', 'password' => 'password'])->assertUnprocessable();
    }

    public function test_leaving_the_builder_role_ends_its_builder_tokens_for_good(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create(['email' => 'bouwer@example.com']);
        $tokens = app(BuilderTokens::class);
        $made = $tokens->create($builder, 'CI', null, $this->owner);
        $this->assertNotNull($made);
        $this->assertNotNull($tokens->resolve($made['plain']));

        $this->confirmed()->patchJson("/api/users/{$builder->id}", ['role' => 'member'])->assertOk();
        $this->confirmed()->patchJson("/api/users/{$builder->id}", ['role' => 'builder'])->assertOk();

        $this->assertNull($tokens->resolve($made['plain']));
    }

    public function test_blocking_ends_the_push_messages_on_every_device(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        foreach ([$member->id, $this->owner->id] as $n => $userId) {
            DB::table('push_subscriptions')->insert(['id' => (string) Str::uuid(), 'user_id' => $userId, 'endpoint' => "https://fcm.googleapis.com/fcm/send/{$n}", 'endpoint_hash' => hash('sha256', (string) $n), 'p256dh' => 'x', 'auth' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->confirmed()->postJson("/api/users/{$member->id}/block")->assertOk();

        $this->assertSame([$this->owner->id], DB::table('push_subscriptions')->pluck('user_id')->all());
    }
}
