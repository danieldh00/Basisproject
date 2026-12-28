<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Auth\SecurityChangeMail;
use App\Domains\Team\AccountActions;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Guessing a password from many addresses, and a sign-in that is halfway when the account is closed off.
 */
final class GuessingTest extends TestCase
{
    use RefreshDatabase;

    public function test_another_address_of_the_same_ipv6_network_gets_no_new_attempts(): void
    {
        User::factory()->create(['email' => 'eigenaar@example.com']);
        foreach (range(1, 5) as $host) {
            $this->guess("2001:db8:1:2::{$host}")->assertUnprocessable();
        }

        $this->guess('2001:db8:1:2:ffff::9')->assertTooManyRequests();
        $this->guess('2001:db8:1:3::1')->assertUnprocessable();
    }

    public function test_many_guesses_from_many_networks_mail_the_account_once_and_never_block_it(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'eigenaar@example.com']);
        foreach (range(1, 49) as $network) {
            $this->guess("192.0.2.{$network}")->assertUnprocessable();
        }
        Mail::assertNothingQueued();

        foreach (range(50, 55) as $network) {
            $this->guess("192.0.2.{$network}")->assertUnprocessable();
        }
        Mail::assertQueuedCount(1);
        Mail::assertQueued(SecurityChangeMail::class, static fn (SecurityChangeMail $mail): bool => $mail->hasTo($user->email));

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->postJson('/api/auth/login', ['email' => 'eigenaar@example.com', 'password' => 'password'])->assertOk();
    }

    /**
     * @param  Closure(User): mixed  $close
     */
    #[DataProvider('closings')]
    public function test_a_sign_in_that_waits_for_its_code_ends_with_the_sessions(Closure $close): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->member()->withTwoFactor()->create(['email' => 'lid@example.com']);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertJson(['two_factor' => true]);

        $close($user);

        $this->postJson('/api/auth/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'Deze inlogpoging geldt niet meer. Laad de pagina opnieuw en log opnieuw in.');
        $this->assertGuest('web');
    }

    /**
     * @return array<string, array{Closure(User): mixed}>
     */
    public static function closings(): array
    {
        return [
            'new password' => [static fn (User $user): bool => $user->forceFill(['password' => Hash::make('een-heel-nieuw-wachtwoord')])->save()],
            'emergency brake' => [static fn (User $user): int => Artisan::call('auth:revoke-sessions', ['email' => $user->email])],
            '2fa reset on the server' => [static fn (User $user): int => Artisan::call('auth:reset-2fa', ['email' => $user->email])],
            'blocked' => [static function (User $user): void {
                app(AccountActions::class)->block($user, User::factory()->create());
            }],
            'blocked and let in again' => [static function (User $user): void {
                $owner = User::factory()->create();
                app(AccountActions::class)->block($user, $owner);
                app(AccountActions::class)->unblock($user, $owner);
            }],
        ];
    }

    public function test_wrong_codes_from_before_a_new_password_do_not_keep_the_account_out(): void
    {
        Mail::fake();
        $user = User::factory()->withTwoFactor()->create(['email' => 'eigenaar@example.com']);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        }
        $this->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])->assertTooManyRequests();

        $user->forceFill(['password' => Hash::make('een-heel-nieuw-wachtwoord')])->save();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'een-heel-nieuw-wachtwoord'])->assertOk();
        $this->postJson('/api/auth/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP')])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    /** @return TestResponse<Response> */
    private function guess(string $address): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])
            ->postJson('/api/auth/login', ['email' => 'eigenaar@example.com', 'password' => 'fout']);
    }
}
