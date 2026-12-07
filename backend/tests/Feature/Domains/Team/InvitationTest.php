<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Team\AccountActions;
use App\Domains\Team\Invitations;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use Tests\TestCase;

/**
 * An invited member chooses a password with a one-time link (ADR 0026).
 */
final class InvitationTest extends TestCase
{
    use RefreshDatabase;

    /** Generated per run, so no password-like literal sits in the repo. */
    private string $password;

    protected function setUp(): void
    {
        parent::setUp();
        $this->password = 'Wachtwoord-'.Str::random(24);
        // HIBP check of the password rule: answer "not found".
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    }

    /** @return array{User, string} */
    private function invite(): array
    {
        $member = User::factory()->member()->create(['email' => 'lid@example.com']);
        parse_str((string) parse_url(app(Invitations::class)->link($member), PHP_URL_FRAGMENT), $query);
        $this->assertIsString($query['token'] ?? null);

        return [$member, $query['token']];
    }

    /** @return array<string, string> */
    private function body(string $token): array
    {
        return ['email' => 'lid@example.com', 'token' => $token, 'password' => $this->password, 'password_confirmation' => $this->password];
    }

    public function test_accepting_sets_the_password_once(): void
    {
        [, $token] = $this->invite();

        $this->postJson('/api/invitations/accept', $this->body($token))->assertOk();
        $this->postJson('/api/invitations/accept', $this->body($token))->assertUnprocessable()->assertJsonValidationErrors('token');

        $this->postJson('/api/auth/login', ['email' => 'lid@example.com', 'password' => $this->password])->assertSuccessful();
    }

    public function test_accepting_signs_out_other_sessions(): void
    {
        [$member, $token] = $this->invite();
        DB::table('sessions')->insert(['id' => 'oude-sessie', 'user_id' => $member->id, 'payload' => '', 'last_activity' => time()]);

        $this->postJson('/api/invitations/accept', $this->body($token))->assertOk();

        $this->assertFalse(DB::table('sessions')->where('user_id', $member->id)->exists());
    }

    public function test_wrong_or_expired_token_is_refused(): void
    {
        [, $token] = $this->invite();
        $this->postJson('/api/invitations/accept', $this->body('fout'))->assertUnprocessable()->assertJsonValidationErrors('token');

        $this->travel(49)->hours();
        $this->postJson('/api/invitations/accept', $this->body($token))->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_blocked_member_cannot_accept(): void
    {
        [$member, $token] = $this->invite();
        $member->forceFill(['blocked_at' => now()])->save();

        $this->postJson('/api/invitations/accept', $this->body($token))->assertUnprocessable();
    }

    public function test_blocking_voids_an_open_invitation(): void
    {
        [$member, $token] = $this->invite();
        $owner = User::factory()->create();
        $actions = app(AccountActions::class);
        $actions->block($member, $owner);
        $actions->unblock($member->refresh(), $owner);

        $this->postJson('/api/invitations/accept', $this->body($token))->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    /** Guard for config/auth.php: invitations share the reset-token table, which is only safe while reset is off. */
    public function test_password_reset_stays_off_while_invitations_share_its_token_table(): void
    {
        if (config('auth.passwords.invites.table') === config('auth.passwords.users.table')) {
            $this->assertFalse(Features::enabled(Features::resetPasswords()), 'Geef uitnodigingen eerst een eigen tokentabel.');
        } else {
            $this->addToAssertionCount(1);
        }
    }

    public function test_password_rules_apply(): void
    {
        [, $token] = $this->invite();

        $this->postJson('/api/invitations/accept', ['email' => 'lid@example.com', 'token' => $token, 'password' => 'kort', 'password_confirmation' => 'kort'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_password_reset_stays_off_while_invitations_share_the_token_table(): void
    {
        // Guard for the pitfall in config/auth.php: a reset token must never accept an invitation.
        $shared = config('auth.passwords.invites.table') === config('auth.passwords.users.table');

        $this->assertFalse(
            $shared && Features::enabled(Features::resetPasswords()),
            'Give invitations their own token table before turning on resetPasswords (ADR 0026).',
        );
    }
}
