<?php

namespace Tests\Feature\Domains\Pwa;

use App\Domains\Audit\AuditEntry;
use App\Domains\Pwa\PwaInviteMail;
use App\Domains\Pwa\PwaPart;
use App\Domains\Pwa\PwaSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The mobile app module (ADR 0053): switches per part, roles per part, enforced on the server.
 */
final class PwaAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->member = User::factory()->member()->withTwoFactor()->create(['email' => 'lid@example.com']);
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    /**
     * @param  string|null  $part  a part to switch (see $partOn) ...
     * @param  string|null  $ownerOnly  ... and a part that only the owner role may use
     * @return array{enabled: bool, parts: array<string, array{enabled: bool, roles: list<string>}>}
     */
    private function payload(bool $enabled = true, ?string $part = null, bool $partOn = true, ?string $ownerOnly = null): array
    {
        $parts = [];
        foreach (['start', 'projects', 'reports', 'capture', 'recipes', 'lists', 'push'] as $name) {
            $roles = $name === 'capture' || $name === 'recipes' || $name === $ownerOnly ? ['owner'] : ['owner', 'member'];
            $parts[$name] = ['enabled' => $name !== $part || $partOn, 'roles' => $roles];
        }

        return ['enabled' => $enabled, 'parts' => $parts];
    }

    /** @param  array{enabled: bool, parts: array<string, array{enabled: bool, roles: list<string>}>}  $payload */
    private function save(array $payload): void
    {
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->putJson('/api/pwa/settings', $payload)->assertOk();
        Cache::flush();
    }

    public function test_module_is_on_by_default_with_role_defaults(): void
    {
        $this->actingAs($this->owner)->getJson('/api/pwa/config')->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.parts', ['start', 'projects', 'reports', 'capture', 'recipes', 'lists', 'push']);
        $this->actingAs($this->member)->getJson('/api/pwa/config')->assertOk()
            ->assertJsonPath('data.parts', ['start', 'projects', 'reports', 'lists', 'push']);
    }

    public function test_builder_gets_no_app(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create();
        $this->actingAs($builder)->getJson('/api/pwa/config')->assertForbidden();
        $this->assertFalse(app(PwaSettings::class)->allows($builder, PwaPart::Start));
    }

    public function test_owner_switches_a_part_off_and_it_follows_everywhere(): void
    {
        $this->save($this->payload(part: 'reports', partOn: false));

        $this->actingAs($this->owner)->getJson('/api/pwa/config')->assertJsonPath('data.parts', ['start', 'projects', 'capture', 'recipes', 'lists', 'push']);
        $this->actingAs($this->owner)->getJson('/api/reports', ['X-Pwa-Part' => 'reports'])->assertForbidden()->assertJsonPath('code', 'pwa_part_off');
        // The desktop app sends no header and is not affected.
        $this->actingAs($this->owner)->getJson('/api/reports')->assertOk();
        $this->assertTrue(AuditEntry::query()->where('event', 'pwa.settings_changed')->where('user_id', $this->owner->id)->exists());
    }

    public function test_module_off_hides_everything(): void
    {
        $this->save($this->payload(enabled: false));

        $this->actingAs($this->owner)->getJson('/api/pwa/config')->assertJsonPath('data.enabled', false)->assertJsonPath('data.parts', []);
        $this->actingAs($this->owner)->getJson('/api/projects', ['X-Pwa-Part' => 'projects'])->assertForbidden();
    }

    public function test_role_link_is_enforced_on_the_server(): void
    {
        $this->save($this->payload(ownerOnly: 'reports'));

        $this->actingAs($this->member)->getJson('/api/pwa/config')->assertJsonPath('data.parts', ['start', 'projects', 'lists', 'push']);
        $this->actingAs($this->member)->getJson('/api/reports', ['X-Pwa-Part' => 'reports'])->assertForbidden()->assertJsonPath('code', 'pwa_part_off');
        $this->actingAs($this->member)->getJson('/api/projects', ['X-Pwa-Part' => 'projects'])->assertOk();
    }

    public function test_unknown_part_is_refused(): void
    {
        $this->actingAs($this->owner)->getJson('/api/projects', ['X-Pwa-Part' => 'nope'])->assertForbidden();
    }

    public function test_settings_are_owner_only_and_need_password_confirmation(): void
    {
        $this->actingAs($this->member)->getJson('/api/pwa/settings')->assertForbidden();
        $this->actingAs($this->member)->putJson('/api/pwa/settings', $this->payload())->assertForbidden();
        $this->actingAs($this->owner)->putJson('/api/pwa/settings', $this->payload())->assertStatus(423);
    }

    public function test_settings_are_validated(): void
    {
        $bad = $this->payload();
        $bad['parts']['start']['roles'] = ['builder'];
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->putJson('/api/pwa/settings', $bad)->assertUnprocessable()->assertJsonValidationErrors(['parts.start.roles.0']);

        $missing = $this->payload();
        unset($missing['parts']['push']);
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->putJson('/api/pwa/settings', $missing)->assertUnprocessable();
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/pwa/config')->assertUnauthorized();
    }

    public function test_owner_mails_a_member_the_app_invitation(): void
    {
        Mail::fake();

        $this->actingAs($this->owner)->postJson("/api/pwa/users/{$this->member->id}/invite")->assertOk()->assertJsonPath('data.sent', true);

        Mail::assertQueued(PwaInviteMail::class, fn (PwaInviteMail $mail): bool => $mail->hasTo('lid@example.com') && str_ends_with($mail->url, '/pwa/'));
        $this->assertTrue(AuditEntry::query()->where('event', 'pwa.invite_sent')->exists());
    }

    public function test_invitation_is_refused_for_a_builder_a_blocked_user_and_when_the_module_is_off(): void
    {
        Mail::fake();
        $builder = User::factory()->builder()->withTwoFactor()->create();
        $this->actingAs($this->owner)->postJson("/api/pwa/users/{$builder->id}/invite")->assertUnprocessable();

        $this->save($this->payload(enabled: false));
        $this->actingAs($this->owner)->postJson("/api/pwa/users/{$this->member->id}/invite")->assertUnprocessable();
        Mail::assertNothingQueued();
    }

    public function test_a_member_cannot_send_invitations(): void
    {
        $this->actingAs($this->member)->postJson("/api/pwa/users/{$this->owner->id}/invite")->assertForbidden();
    }

    public function test_unknown_user_is_a_404(): void
    {
        $this->actingAs($this->owner)->postJson('/api/pwa/users/0193a1c2-7d4e-7f00-8a00-0000000000ff/invite')->assertNotFound();
    }

    /** @param  array<string, string>  $parts */
    private function saveRights(User $target, array $parts): void
    {
        $all = ['start' => 'follow', 'projects' => 'follow', 'reports' => 'follow', 'capture' => 'follow', 'recipes' => 'follow', 'lists' => 'follow', 'push' => 'follow'];
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->putJson("/api/pwa/users/{$target->id}/rights", ['parts' => [...$all, ...$parts]])->assertOk();
        Cache::flush();
    }

    public function test_user_override_wins_over_the_role_in_both_directions(): void
    {
        $this->saveRights($this->member, ['capture' => 'allow', 'reports' => 'deny']);

        $this->actingAs($this->member)->getJson('/api/pwa/config')->assertJsonPath('data.parts', ['start', 'projects', 'capture', 'lists', 'push']);
        $this->actingAs($this->member)->getJson('/api/reports', ['X-Pwa-Part' => 'reports'])->assertForbidden()->assertJsonPath('code', 'pwa_part_off');
        $this->actingAs($this->member)->getJson('/api/projects', ['X-Pwa-Part' => 'projects'])->assertOk();
        // Another member keeps following the role.
        $other = User::factory()->member()->withTwoFactor()->create();
        $this->actingAs($other)->getJson('/api/pwa/config')->assertJsonPath('data.parts', ['start', 'projects', 'reports', 'lists', 'push']);
        $this->assertTrue(AuditEntry::query()->where('event', 'pwa.user_rights_changed')->exists());
    }

    public function test_override_never_beats_the_part_or_module_switch(): void
    {
        $this->saveRights($this->member, ['capture' => 'allow']);
        $this->save($this->payload(part: 'capture', partOn: false));
        $this->actingAs($this->member)->getJson('/api/pwa/config')->assertJsonPath('data.parts', ['start', 'projects', 'reports', 'lists', 'push']);

        $this->save($this->payload(enabled: false));
        $this->actingAs($this->member)->getJson('/api/pwa/config')->assertJsonPath('data.enabled', false);
    }

    public function test_saving_the_settings_keeps_the_user_overrides(): void
    {
        $this->saveRights($this->member, ['capture' => 'allow']);
        $this->save($this->payload());

        $this->actingAs($this->owner)->getJson("/api/pwa/users/{$this->member->id}/rights")->assertOk()
            ->assertJsonPath('data.parts.capture', 'allow')
            ->assertJsonPath('data.parts.start', 'follow')
            ->assertJsonPath('data.role_allows.capture', false)
            ->assertJsonPath('data.role_allows.start', true);
        $this->actingAs($this->owner)->getJson('/api/pwa/settings')->assertOk()->assertJsonMissingPath('data.users');
    }

    public function test_follow_removes_an_override(): void
    {
        $this->saveRights($this->member, ['capture' => 'allow']);
        $this->saveRights($this->member, ['capture' => 'follow']);

        $this->actingAs($this->member)->getJson('/api/pwa/config')->assertJsonPath('data.parts', ['start', 'projects', 'reports', 'lists', 'push']);
    }

    public function test_rights_are_owner_only_confirmed_and_validated(): void
    {
        $this->actingAs($this->member)->getJson("/api/pwa/users/{$this->member->id}/rights")->assertForbidden();
        $this->actingAs($this->member)->putJson("/api/pwa/users/{$this->member->id}/rights", ['parts' => []])->assertForbidden();

        $body = ['parts' => ['start' => 'follow', 'projects' => 'follow', 'reports' => 'follow', 'capture' => 'follow', 'recipes' => 'follow', 'lists' => 'follow', 'push' => 'follow']];
        $this->actingAs($this->owner)->putJson("/api/pwa/users/{$this->member->id}/rights", $body)->assertStatus(423);

        $body['parts']['push'] = 'maybe';
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->putJson("/api/pwa/users/{$this->member->id}/rights", $body)->assertUnprocessable()->assertJsonValidationErrors(['parts.push']);
        unset($body['parts']['push']);
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->putJson("/api/pwa/users/{$this->member->id}/rights", $body)->assertUnprocessable();
    }

    public function test_rights_exist_only_for_members(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create();
        $this->actingAs($this->owner)->getJson("/api/pwa/users/{$builder->id}/rights")->assertNotFound();
        $this->actingAs($this->owner)->getJson("/api/pwa/users/{$this->owner->id}/rights")->assertNotFound();
        $this->actingAs($this->owner)->getJson('/api/pwa/users/0193a1c2-7d4e-7f00-8a00-0000000000ff/rights')->assertNotFound();
    }
}
