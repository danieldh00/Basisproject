<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Audit\AuditEntry;
use App\Domains\Push\PushSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Domains\Push\PushTestSubscription;
use Tests\TestCase;

final class PasswordChangeTest extends TestCase
{
    use ConnectorTokenFixture;
    use RefreshDatabase;

    private const string NEW_PASSWORD = 'een-lang-nieuw-wachtwoord';

    public function test_owner_changes_password_with_current_password(): void
    {
        $user = User::factory()->create();
        $token = $this->createConnectorToken($user->id);

        $this->actingAs($user)->putJson('/api/auth/user/password', [
            'current_password' => 'password',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertOk();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, (string) $user->fresh()?->password));
        $this->assertTrue(AuditEntry::query()->where('event', 'auth.password_changed')->where('user_id', $user->id)->exists());
        $this->assertConnectorTokenRevoked($token);
    }

    public function test_own_session_survives_and_other_sessions_lose_their_hash(): void
    {
        $user = User::factory()->create();
        $spa = ['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'];

        // First stateful request stores the password hash in the session (Sanctum AuthenticateSession).
        $this->actingAs($user)->withHeaders($spa)->getJson('/api/me')->assertOk();
        $oldHash = session('password_hash_web');
        $this->assertIsString($oldHash);

        $this->withHeaders($spa)->putJson('/api/auth/user/password', [
            'current_password' => 'password',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertOk();

        $this->assertNotSame($oldHash, session('password_hash_web'));
        $this->withHeaders($spa)->getJson('/api/me')->assertOk();

        // Another session still carries the old hash: signed out on /api and on /api/auth.
        $this->flushSession();
        $this->actingAs($user)->withSession(['password_hash_web' => $oldHash])
            ->withHeaders($spa)->getJson('/api/me')->assertUnauthorized();
        $this->flushSession();
        $this->actingAs($user)->withSession(['password_hash_web' => $oldHash])
            ->getJson('/api/auth/user/two-factor-qr-code')->assertUnauthorized();
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/auth/user/password', [
            'current_password' => 'fout',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('password', (string) $user->fresh()?->password));
    }

    public function test_short_or_unconfirmed_password_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())->putJson('/api/auth/user/password', [
            'current_password' => 'password',
            'password' => 'kort',
            'password_confirmation' => 'anders',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_password_longer_than_72_characters_is_rejected(): void
    {
        $long = str_repeat('a', 73);

        // bcrypt only uses the first 72 bytes; reject instead of silently truncating.
        $this->actingAs(User::factory()->create())->putJson('/api/auth/user/password', [
            'current_password' => 'password',
            'password' => $long,
            'password_confirmation' => $long,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    /** Without a call to the internet: the app container has none (ADR 0108). */
    #[DataProvider('commonPasswords')]
    public function test_a_password_everybody_tries_first_is_rejected(string $password): void
    {
        Http::preventStrayRequests();

        $this->actingAs(User::factory()->create())->putJson('/api/auth/user/password', [
            'current_password' => 'password',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertUnprocessable()->assertJsonPath('errors.password.0', 'Dit wachtwoord wordt te vaak gebruikt. Kies een ander.');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function commonPasswords(): array
    {
        return [
            'from the list' => ['1qaz2wsx3edc'],
            'from the list, with capitals' => ['PassWord1234'],
            'a Dutch first guess' => ['Welkom123456!'],
            'digits around the word' => ['2026-Wachtwoord-01'],
        ];
    }

    public function test_the_other_devices_stop_getting_push_messages(): void
    {
        $user = User::factory()->create();
        PushTestSubscription::of($user, 'https://fcm.googleapis.com/fcm/send/this-browser');
        PushTestSubscription::of($user, 'https://fcm.googleapis.com/fcm/send/lost-phone');

        $this->actingAs($user)->putJson('/api/auth/user/password', [
            'current_password' => 'password',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
            'push_endpoint' => 'https://fcm.googleapis.com/fcm/send/this-browser',
        ])->assertOk();

        $this->assertSame(['https://fcm.googleapis.com/fcm/send/this-browser'], PushSubscription::query()->pluck('endpoint')->all());
    }

    public function test_guest_cannot_change_password(): void
    {
        $this->putJson('/api/auth/user/password', [])->assertUnauthorized();
    }
}
