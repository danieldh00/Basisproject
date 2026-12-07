<?php

namespace Tests\Feature\Domains\Access;

use App\Domains\Access\AccessSwitch;
use App\Domains\Audit\AuditEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The owner's switch for the Cloudflare Access check (ADR 0027).
 */
final class AccessSwitchTest extends TestCase
{
    use AccessTestKeys;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccess();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    /** @return array<string, string> */
    private function viaAccess(): array
    {
        return ['Cf-Access-Jwt-Assertion' => $this->jwt()];
    }

    private function confirmed(): self
    {
        return $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_check_is_on_by_default_and_shown(): void
    {
        $this->confirmed()->getJson('/api/access', $this->viaAccess())->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.through_access', true);
    }

    public function test_switching_off_needs_a_password_confirmation(): void
    {
        $this->actingAs($this->owner)->putJson('/api/access', ['enabled' => false], $this->viaAccess())->assertStatus(423);
        $this->assertTrue(app(AccessSwitch::class)->enabled());
    }

    public function test_owner_switches_the_check_off_and_requests_pass_without_jwt(): void
    {
        $this->confirmed()->putJson('/api/access', ['enabled' => false], $this->viaAccess())->assertOk()->assertJsonPath('data.enabled', false);
        $this->assertTrue(AuditEntry::query()->where('event', 'access.check_disabled')->where('user_id', $this->owner->id)->exists());

        $this->getJson('/api/status')->assertOk();
    }

    public function test_switching_on_again_requires_coming_through_access(): void
    {
        app(AccessSwitch::class)->set(false, $this->owner->id);

        $this->confirmed()->putJson('/api/access', ['enabled' => true])->assertUnprocessable()->assertJsonValidationErrors('enabled');
        $this->assertFalse(app(AccessSwitch::class)->enabled());

        $this->confirmed()->putJson('/api/access', ['enabled' => true], $this->viaAccess())->assertOk()->assertJsonPath('data.enabled', true);
        $this->assertTrue(AuditEntry::query()->where('event', 'access.check_enabled')->exists());
        $this->getJson('/api/status')->assertForbidden();
    }

    public function test_member_cannot_reach_the_switch(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();

        $this->actingAs($member)->getJson('/api/access', $this->viaAccess())->assertForbidden()->assertJsonPath('code', 'owner_only');
    }

    public function test_invalid_value_is_refused(): void
    {
        $this->confirmed()->putJson('/api/access', ['enabled' => 'misschien'], $this->viaAccess())->assertUnprocessable()->assertJsonValidationErrors('enabled');
    }
}
