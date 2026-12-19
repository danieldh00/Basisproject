<?php

namespace Tests\Feature\Domains\Pwa;

use App\Domains\Audit\AuditEntry;
use App\Domains\Pwa\PwaSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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

    /** @return array<string, mixed> */
    private function payload(bool $enabled = true, ?string $part = null, bool $partOn = true): array
    {
        $parts = [];
        foreach (['start', 'projects', 'reports', 'capture', 'push'] as $name) {
            $parts[$name] = ['enabled' => true, 'roles' => $name === 'capture' ? ['owner'] : ['owner', 'member']];
        }
        if ($part !== null) {
            $parts[$part]['enabled'] = $partOn;
        }

        return ['enabled' => $enabled, 'parts' => $parts];
    }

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
            ->assertJsonPath('data.parts', ['start', 'projects', 'reports', 'capture', 'push']);
        $this->actingAs($this->member)->getJson('/api/pwa/config')->assertOk()
            ->assertJsonPath('data.parts', ['start', 'projects', 'reports', 'push']);
    }

    public function test_builder_gets_no_app(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create();
        $this->actingAs($builder)->getJson('/api/pwa/config')->assertForbidden();
        $this->assertFalse(app(PwaSettings::class)->allows($builder, \App\Domains\Pwa\PwaPart::Start));
    }

    public function test_owner_switches_a_part_off_and_it_follows_everywhere(): void
    {
        $this->save($this->payload(part: 'reports', partOn: false));

        $this->actingAs($this->owner)->getJson('/api/pwa/config')->assertJsonPath('data.parts', ['start', 'projects', 'capture', 'push']);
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
        $payload = $this->payload();
        $payload['parts']['reports']['roles'] = ['owner'];
        $this->save($payload);

        $this->actingAs($this->member)->getJson('/api/pwa/config')->assertJsonPath('data.parts', ['start', 'projects', 'push']);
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
}
