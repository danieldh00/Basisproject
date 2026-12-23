<?php

namespace Tests\Feature\Domains\ExternalSource;

use App\Domains\ExternalSource\Client\SourceError;
use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\Sync\SyncExternalSourceJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Tokens of sources set in the app (ADR 0020): password confirmation, encryption at rest, never in an answer,
 * precedence over the file fallback, audit without the secret.
 */
final class CredentialsApiTest extends TestCase
{
    use ExternalSourceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSources();
        // Like the SPA: a stateful Sanctum request has a session, which the password confirmation needs.
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    private function confirmedOwner(): User
    {
        $user = $this->owner();
        $this->withSession(['auth.password_confirmed_at' => time()]);

        return $user;
    }

    private function url(ExternalSource $source): string
    {
        return "/api/external-sources/{$source->id}/credentials";
    }

    public function test_guests_get_401_and_users_without_2fa_get_403(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $this->putJson($this->url($source), ['token' => $this->books->token])->assertUnauthorized();
        $this->deleteJson($this->url($source))->assertUnauthorized();

        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->putJson($this->url($source), ['token' => $this->books->token])->assertForbidden();
        $this->deleteJson($this->url($source))->assertForbidden();
    }

    public function test_setting_a_token_requires_a_recent_password_confirmation(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $this->owner();

        $this->putJson($this->url($source), ['token' => $this->books->token])->assertStatus(423);
        $this->deleteJson($this->url($source))->assertStatus(423);
        $this->assertDatabaseCount('external_source_credentials', 0);
    }

    public function test_unknown_source_is_404(): void
    {
        $this->confirmedOwner();
        $this->putJson('/api/external-sources/'.Str::uuid().'/credentials', ['token' => $this->books->token])->assertNotFound();
        $this->deleteJson('/api/external-sources/'.Str::uuid().'/credentials')->assertNotFound();
    }

    public function test_token_is_stored_encrypted_never_returned_and_used_for_the_sync(): void
    {
        // No file for this source: only the token from the app can make the sync work.
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $this->confirmedOwner();

        $response = $this->putJson($this->url($source), ['token' => $this->books->token])->assertOk()
            ->assertJsonPath('data.credentials.stored', true)
            ->assertJsonPath('data.credentials.hint', substr($this->books->token, -4))
            ->assertJsonPath('data.credentials.access', false)
            // QUEUE_CONNECTION=sync: the sync queued by the save already ran against the fake.
            ->assertJsonPath('data.sync_error', null)
            ->assertJsonPath('data.contract_version', '1.0.0');
        $this->assertStringNotContainsString($this->books->token, (string) $response->getContent());

        $raw = DB::table('external_source_credentials')->where('source_id', $source->id)->value('token');
        $this->assertIsString($raw);
        $this->assertStringNotContainsString($this->books->token, $raw);

        $audit = DB::table('audit_log')->where('event', 'external_source.credentials_set')->value('context');
        $this->assertIsString($audit);
        $this->assertStringNotContainsString($this->books->token, $audit);
    }

    public function test_disabled_source_queues_no_sync_on_save_or_delete(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $source->forceFill(['enabled' => false])->save();
        $this->confirmedOwner();
        Queue::fake();

        $this->putJson($this->url($source), ['token' => $this->books->token])->assertOk()->assertJsonPath('data.credentials.stored', true);
        $this->deleteJson($this->url($source))->assertOk()->assertJsonPath('data.credentials.stored', false);

        Queue::assertNotPushed(SyncExternalSourceJob::class);
    }

    public function test_app_token_wins_over_the_file_and_delete_falls_back_to_the_file(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $this->secret('boeken', 'verkeerd-token-uit-bestand-0000');
        $this->confirmedOwner();

        $this->putJson($this->url($source), ['token' => $this->books->token])->assertOk()->assertJsonPath('data.sync_error', null);

        $this->deleteJson($this->url($source))->assertOk()->assertJsonPath('data.credentials.stored', false);
        $this->assertDatabaseHas('audit_log', ['event' => 'external_source.credentials_deleted']);
        $this->postJson("/api/external-sources/{$source->id}/sync")->assertStatus(202);
        $this->assertSame(SourceError::Unauthorized, ExternalSource::findForApi($source->id)->sync_error);
    }

    public function test_access_service_token_is_sent_when_both_halves_are_set(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $this->confirmedOwner();

        $this->putJson($this->url($source), ['token' => $this->books->token, 'access_client_id' => 'abc.access', 'access_client_secret' => 'geheim-access-1234'])
            ->assertOk()->assertJsonPath('data.credentials.access', true);

        $last = end($this->books->requests);
        $this->assertNotFalse($last);
        $this->assertSame('abc.access', $last->header('CF-Access-Client-Id')[0] ?? null);
    }

    public function test_replacing_without_access_clears_the_old_access_token(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $this->confirmedOwner();
        $this->putJson($this->url($source), ['token' => $this->books->token, 'access_client_id' => 'abc.access', 'access_client_secret' => 'geheim-access-1234'])->assertOk();

        $this->putJson($this->url($source), ['token' => $this->books->token])->assertOk()->assertJsonPath('data.credentials.access', false);
        $row = DB::table('external_source_credentials')->where('source_id', $source->id)->first(['access_client_id', 'access_client_secret']);
        $this->assertNotNull($row);
        $this->assertNull($row->access_client_id);
        $this->assertNull($row->access_client_secret);
        $this->assertDatabaseHas('audit_log', ['event' => 'external_source.credentials_set']);
    }

    public function test_undecryptable_app_token_shows_as_no_secret(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $this->confirmedOwner();
        $this->putJson($this->url($source), ['token' => $this->books->token])->assertOk();
        // As after an APP_KEY change without APP_PREVIOUS_KEYS: the stored ciphertext no longer decrypts.
        DB::table('external_source_credentials')->where('source_id', $source->id)->update(['token' => 'onleesbaar']);

        $this->postJson("/api/external-sources/{$source->id}/sync")->assertStatus(202);
        $this->assertSame(SourceError::NoSecret, ExternalSource::findForApi($source->id)->sync_error);
    }

    public function test_token_without_file_reference_and_without_app_token_is_no_secret(): void
    {
        $this->owner();
        $id = $this->postJson('/api/external-sources', ['name' => 'Boeken', 'base_url' => $this->books->baseUrl])->assertCreated()
            ->assertJsonPath('data.secret_ref', null)
            ->assertJsonPath('data.credentials.stored', false)
            ->json('data.id');
        $this->assertIsString($id);
        $this->assertSame(SourceError::NoSecret, ExternalSource::findForApi($id)->sync_error);
    }

    public function test_credentials_go_with_the_source(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $this->confirmedOwner();
        $this->putJson($this->url($source), ['token' => $this->books->token])->assertOk();

        $this->deleteJson("/api/external-sources/{$source->id}")->assertNoContent();
        $this->assertDatabaseCount('external_source_credentials', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'missing token' => [[], 'token'],
            'short token' => [['token' => 'kort'], 'token'],
            'token with space' => [['token' => 'twee woorden token 1234'], 'token'],
            'token with newline' => [['token' => str_repeat('a', 20)."\n".str_repeat('b', 4)], 'token'],
            'token with non-ascii' => [['token' => str_repeat('a', 20)."\u{1F511}"], 'token'],
            'access id without secret' => [['token' => 'goed-token-0123456789', 'access_client_id' => 'abc'], 'access_client_secret'],
            'access secret without id' => [['token' => 'goed-token-0123456789', 'access_client_secret' => 'abc'], 'access_client_id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_422(array $input, string $field): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $this->confirmedOwner();
        $this->putJson($this->url($source), $input)->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    public function test_a_new_address_drops_the_stored_token_and_does_not_get_the_old_one(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken', false);
        $source->forceFill(['secret_ref' => null])->save();
        $this->confirmedOwner();
        $this->putJson($this->url($source), ['token' => $this->books->token])->assertOk();
        $sent = count($this->books->requests);

        // Without a recent password confirmation: the address may change, the token does not go along.
        $this->withSession(['auth.password_confirmed_at' => 0]);
        $this->patchJson("/api/external-sources/{$source->id}", ['base_url' => $this->books->baseUrl.'/ander'])->assertOk()
            ->assertJsonPath('data.credentials.stored', false);

        $this->assertDatabaseCount('external_source_credentials', 0);
        $this->assertCount($sent, $this->books->requests);
        $this->assertSame(SourceError::NoSecret, ExternalSource::findForApi($source->id)->sync_error);
    }

    public function test_coupling_a_token_file_to_an_address_needs_a_password_confirmation(): void
    {
        Queue::fake();
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->owner();

        $this->patchJson("/api/external-sources/{$source->id}", ['base_url' => 'https://ander.example'])->assertStatus(423);
        $this->patchJson("/api/external-sources/{$source->id}", ['secret_ref' => 'ander'])->assertStatus(423);
        $this->postJson('/api/external-sources', ['name' => 'Nieuw', 'base_url' => 'https://nieuw.example', 'secret_ref' => 'nieuw'])->assertStatus(423);
        $this->assertDatabaseHas('external_sources', ['id' => $source->id, 'base_url' => $this->books->baseUrl, 'secret_ref' => 'boeken']);
        $this->assertDatabaseCount('external_sources', 1);
        // Everything else stays free, also when the form sends the same address and file name again.
        $this->patchJson("/api/external-sources/{$source->id}", ['name' => 'Leeslijst', 'base_url' => $this->books->baseUrl, 'secret_ref' => 'boeken'])->assertOk();

        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->patchJson("/api/external-sources/{$source->id}", ['base_url' => 'https://ander.example'])->assertOk()->assertJsonPath('data.secret_ref', 'boeken');
    }
}
