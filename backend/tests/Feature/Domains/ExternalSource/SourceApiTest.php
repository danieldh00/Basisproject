<?php

namespace Tests\Feature\Domains\ExternalSource;

use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalRecord;
use App\Domains\ExternalSource\Sync\SourceSync;
use App\Domains\ExternalSource\Sync\SyncExternalSourceJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SourceApiTest extends TestCase
{
    use ExternalSourceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSources();
    }

    /** A token file on the server is coupled to an address only after a recent password confirmation (ADR 0089). */
    private function confirmedOwner(): void
    {
        $this->owner();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost'])->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_guests_get_401_and_users_without_2fa_get_403(): void
    {
        $this->getJson('/api/external-sources')->assertUnauthorized();
        $this->postJson('/api/external-sources', [])->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/external-sources')->assertForbidden();
    }

    public function test_create_queues_a_first_sync_and_lists_with_collections(): void
    {
        $this->confirmedOwner();
        $this->secret('boeken', $this->books->token);

        $id = $this->postJson('/api/external-sources', ['name' => 'Boeken', 'base_url' => 'https://boeken.example/', 'secret_ref' => 'boeken'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Boeken')
            ->assertJsonPath('data.base_url', 'https://boeken.example')
            ->assertJsonPath('data.enabled', true)
            ->json('data.id');
        $this->assertIsString($id);

        // QUEUE_CONNECTION=sync: the first sync already ran against the fake.
        $data = $this->getJson('/api/external-sources')->assertOk()
            ->assertJsonPath('data.0.contract_version', '1.0.0')
            ->assertJsonPath('data.0.collections.0.name', 'authors')
            ->assertJsonPath('data.0.collections.1.name', 'books')
            ->assertJsonPath('data.0.open_changes.pending', 0)
            ->json('data.0');
        $this->assertIsArray($data);
        $this->assertSame(['id', 'name', 'base_url', 'secret_ref', 'enabled', 'contract_version', 'app_name', 'app_version', 'last_sync_at', 'sync_attempted_at', 'sync_error', 'created_at', 'updated_at', 'collections', 'open_changes', 'credentials'], array_keys($data));
        $this->assertDatabaseHas('audit_log', ['event' => 'external_source.created']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidSources(): array
    {
        $valid = ['name' => 'Boeken', 'base_url' => 'https://boeken.example', 'secret_ref' => 'boeken'];

        return [
            'no name' => [[...$valid, 'name' => ''], 'name'],
            'http' => [[...$valid, 'base_url' => 'http://boeken.example'], 'base_url'],
            'credentials in url' => [[...$valid, 'base_url' => 'https://user:pw@boeken.example'], 'base_url'],
            'query in url' => [[...$valid, 'base_url' => 'https://boeken.example/?x=1'], 'base_url'],
            'no url' => [[...$valid, 'base_url' => 'boeken'], 'base_url'],
            'path traversal ref' => [[...$valid, 'secret_ref' => '../etc'], 'secret_ref'],
            'upper case ref' => [[...$valid, 'secret_ref' => 'Boeken'], 'secret_ref'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidSources')]
    public function test_invalid_input_is_422(array $payload, string $field): void
    {
        $this->owner();
        $this->postJson('/api/external-sources', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_name_and_secret_ref_are_unique(): void
    {
        $this->source($this->books, 'Boeken', 'boeken');
        $this->owner();

        $this->postJson('/api/external-sources', ['name' => 'Boeken', 'base_url' => 'https://x.example', 'secret_ref' => 'boeken'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'secret_ref']);
    }

    public function test_http_is_allowed_only_when_configured(): void
    {
        config(['services.external_sources.allow_http' => true]);
        Queue::fake();
        $this->confirmedOwner();

        $this->postJson('/api/external-sources', ['name' => 'Lokaal', 'base_url' => 'http://lokaal.test:3000', 'secret_ref' => 'lokaal'])->assertCreated();
    }

    public function test_unknown_source_is_404(): void
    {
        $this->owner();
        $id = (string) Str::uuid();

        $this->getJson("/api/external-sources/{$id}")->assertNotFound();
        $this->patchJson("/api/external-sources/{$id}", ['name' => 'X'])->assertNotFound();
        $this->deleteJson("/api/external-sources/{$id}")->assertNotFound();
        $this->postJson("/api/external-sources/{$id}/sync")->assertNotFound();
        $this->getJson('/api/external-sources/geen-uuid')->assertNotFound();
    }

    public function test_changing_the_url_drops_the_old_mirror_and_resyncs(): void
    {
        $this->books->put('books', 'b1', ['title' => 'Dune']);
        $source = $this->source($this->books, 'Boeken', 'boeken');
        app(SourceSync::class)->sync($source);
        $this->assertSame(1, ExternalRecord::query()->where('source_id', $source->id)->count());
        $this->confirmedOwner();
        Queue::fake();
        $version = ExternalRecord::query()->where('source_id', $source->id)->value('remote_version');
        $this->putJson("/api/external-sources/{$source->id}/collections/books/records/b1", ['data' => ['title' => 'Open'], 'version' => $version])->assertAccepted();

        $this->patchJson("/api/external-sources/{$source->id}", ['base_url' => 'https://notities.example'])
            ->assertOk()
            ->assertJsonPath('data.contract_version', null)
            ->assertJsonPath('data.collections', []);

        $this->assertSame(0, ExternalCollection::query()->where('source_id', $source->id)->count());
        $this->assertSame(0, DB::table('external_changes')->where('source_id', $source->id)->count());
        $context = DB::table('audit_log')->where('event', 'external_source.updated')->value('context');
        $this->assertIsString($context);
        $decoded = json_decode($context, true);
        $this->assertIsArray($decoded);
        $this->assertSame(1, $decoded['dropped_changes'] ?? null, 'the dropped open change is counted in the audit');
        Queue::assertPushed(SyncExternalSourceJob::class);
    }

    public function test_renaming_keeps_the_mirror(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        app(SourceSync::class)->sync($source);
        $this->owner();
        Queue::fake();

        $this->patchJson("/api/external-sources/{$source->id}", ['name' => 'Leeslijst'])->assertOk()->assertJsonPath('data.name', 'Leeslijst');

        $this->assertSame(2, ExternalCollection::query()->where('source_id', $source->id)->count());
        Queue::assertNothingPushed();
    }

    public function test_delete_removes_the_source_and_its_mirror_only(): void
    {
        $this->books->put('books', 'b1', ['title' => 'Dune']);
        $this->notes->put('notes', 'n1', ['text' => 'Blijft']);
        $books = $this->source($this->books, 'Boeken', 'boeken');
        $notes = $this->source($this->notes, 'Notities', 'notities');
        $sync = app(SourceSync::class);
        $sync->sync($books);
        $sync->sync($notes);
        $this->owner();

        $this->deleteJson("/api/external-sources/{$books->id}")->assertNoContent();

        $this->assertSame(0, DB::table('external_records')->where('source_id', $books->id)->count());
        $this->assertSame(1, DB::table('external_records')->where('source_id', $notes->id)->count());
    }

    public function test_manual_sync_queues_a_job_and_refuses_a_disabled_source(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->owner();
        Queue::fake();

        $this->postJson("/api/external-sources/{$source->id}/sync")->assertAccepted();
        Queue::assertPushed(SyncExternalSourceJob::class, 1);

        $source->enabled = false;
        $source->save();
        $this->postJson("/api/external-sources/{$source->id}/sync")->assertUnprocessable()->assertJsonValidationErrors('enabled');
    }
}
