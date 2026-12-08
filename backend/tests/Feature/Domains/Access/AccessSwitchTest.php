<?php

namespace Tests\Feature\Domains\Access;

use App\Domains\Access\AccessSwitch;
use App\Domains\Audit\AuditEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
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
        app(AccessSwitch::class)->forget();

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

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/access', $this->viaAccess())->assertUnauthorized();
        $this->putJson('/api/access', ['enabled' => false], $this->viaAccess())->assertUnauthorized();
    }

    public function test_builder_cannot_reach_the_switch(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create();

        $this->actingAs($builder)->getJson('/api/access', $this->viaAccess())->assertForbidden()->assertJsonPath('code', 'owner_only');
    }

    public function test_unreadable_stored_value_keeps_the_check_on(): void
    {
        DB::table('app_settings')->insert([
            'id' => (string) Str::uuid7(),
            'key' => 'cloudflare_access',
            'value' => json_encode(['enabled' => 'nee']),
            'updated_at' => now(),
        ]);
        Cache::flush();

        $this->assertTrue(app(AccessSwitch::class)->enabled());
        $this->getJson('/api/status')->assertForbidden();
    }

    public function test_database_error_keeps_the_check_on(): void
    {
        Schema::drop('app_settings');
        Cache::flush();

        $this->assertTrue(app(AccessSwitch::class)->enabled());
        $this->getJson('/api/status')->assertForbidden();
    }
}
