<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Auth\SecurityChangeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class SecurityChangeMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_gets_a_mail_after_a_password_change(): void
    {
        Mail::fake();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/auth/user/password', [
            'current_password' => 'password',
            'password' => 'een-lang-nieuw-wachtwoord',
            'password_confirmation' => 'een-lang-nieuw-wachtwoord',
        ])->assertOk();

        Mail::assertQueued(SecurityChangeMail::class, fn (SecurityChangeMail $m) => $m->hasTo($user->email)
            && $m->change === 'wachtwoord gewijzigd');
    }

    public function test_owner_gets_a_mail_after_disabling_2fa(): void
    {
        Mail::fake();
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->deleteJson('/api/auth/user/two-factor-authentication')->assertOk();

        Mail::assertQueued(SecurityChangeMail::class, fn (SecurityChangeMail $m) => $m->change === 'tweestapsverificatie uitgeschakeld');
    }

    public function test_a_failed_password_change_sends_nothing(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/auth/user/password', [
            'current_password' => 'fout',
            'password' => 'een-lang-nieuw-wachtwoord',
            'password_confirmation' => 'een-lang-nieuw-wachtwoord',
        ])->assertUnprocessable();

        Mail::assertNothingQueued();
    }

    public function test_mail_shows_the_moment_of_the_change_not_of_rendering(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6)->setTime(9, 0));
        $mail = new SecurityChangeMail('wachtwoord gewijzigd');
        $this->travel(3)->hours();

        $this->assertStringContainsString('06-12-2026 10:00', $mail->render());
    }

    public function test_mail_body_escapes_and_names_the_change(): void
    {
        $html = (new SecurityChangeMail('wachtwoord <gewijzigd>'))->render();

        $this->assertStringContainsString('wachtwoord &lt;gewijzigd&gt;', $html);
        $this->assertStringContainsString('auth:revoke-sessions', $html);
    }
}
