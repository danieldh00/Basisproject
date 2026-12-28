<?php

namespace Tests\Feature\Domains\ExternalSource;

use App\Domains\ExternalSource\Changes\ChangeQueue;
use App\Domains\ExternalSource\Changes\ChangeSender;
use App\Domains\ExternalSource\Changes\SendExternalChangeJob;
use App\Domains\ExternalSource\ExternalChange;
use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\Sync\SourceSync;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

final class RecordApiTest extends TestCase
{
    use ExternalSourceFixtures;
    use RefreshDatabase;

    private ExternalSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSources();
        $this->books->put('books', 'b1', ['title' => 'Dune', 'pages' => 412, 'status' => 'read', 'notes' => 'Woestijn']);
        $this->books->put('books', 'b2', ['title' => 'Emma', 'pages' => 320, 'status' => 'wish']);
        $this->books->put('books', 'b3', ['title' => 'Ulysses', 'pages' => 730, 'status' => 'wish']);
        $this->source = $this->source($this->books, 'Boeken', 'boeken');
        $this->resync();
        $this->owner();
    }

    private function resync(): void
    {
        app(SourceSync::class)->sync(ExternalSource::findForApi($this->source->id));
    }

    private function url(string $suffix = ''): string
    {
        return "/api/external-sources/{$this->source->id}/collections/books/records{$suffix}";
    }

    private function version(string $id): int
    {
        $version = $this->getJson($this->url("/{$id}"))->assertOk()->json('data.version');
        $this->assertIsInt($version);

        return $version;
    }

    public function test_list_pages_sorts_and_returns_the_collection_description(): void
    {
        $response = $this->getJson($this->url('?per_page=2&sort=pages&dir=asc'))->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.remote_id', 'b2')
            ->assertJsonPath('data.1.remote_id', 'b1')
            ->assertJsonPath('data.0.change', null)
            ->assertJsonPath('collection.name', 'books')
            ->assertJsonPath('collection.title_field', 'title')
            ->assertJsonPath('collection.fields.0.name', 'title')
            ->assertJsonPath('collection.count', 3);
        $row = $response->json('data.0');
        $this->assertIsArray($row);
        $this->assertSame(['remote_id', 'version', 'deleted', 'data', 'synced_at', 'change'], array_keys($row));

        $this->getJson($this->url('?per_page=2&page=2&sort=pages&dir=asc'))->assertJsonPath('data.0.remote_id', 'b3');
    }

    public function test_search_and_filter_use_the_fields_from_meta(): void
    {
        $this->getJson($this->url('?q=woestijn'))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.remote_id', 'b1');
        $this->getJson($this->url('?q=100%25'))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($this->url('?filter[status]=wish'))->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson($this->url('?filter[bestaatniet]=x'))->assertUnprocessable()->assertJsonValidationErrors('filter');
        $this->getJson($this->url('?sort=bestaatniet'))->assertUnprocessable()->assertJsonValidationErrors('sort');
        $this->getJson($this->url('?per_page=500'))->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_deleted_records_only_on_request(): void
    {
        $this->books->tombstone('books', 'b3');
        $this->resync();

        $this->getJson($this->url())->assertJsonPath('meta.total', 2);
        $this->getJson($this->url('?deleted=1'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.deleted', true);
    }

    public function test_unknown_collection_record_or_source_is_404(): void
    {
        $this->getJson("/api/external-sources/{$this->source->id}/collections/onbekend/records")->assertNotFound();
        $this->getJson($this->url('/onbekend'))->assertNotFound();
        $this->getJson('/api/external-sources/'.Str::uuid().'/collections/books/records')->assertNotFound();
        // A collection of another source is not reachable through this one.
        $notes = $this->source($this->notes, 'Notities', 'notities');
        app(SourceSync::class)->sync($notes);
        $this->getJson("/api/external-sources/{$this->source->id}/collections/notes/records")->assertNotFound();
    }

    public function test_update_is_sent_with_if_match_and_lands_in_the_mirror(): void
    {
        $version = $this->version('b1');

        $this->putJson($this->url('/b1'), ['data' => ['title' => 'Dune Messiah', 'readingTime' => 99], 'version' => $version])
            ->assertAccepted()
            ->assertJsonPath('data.action', 'update')
            ->assertJsonPath('data.status', 'pending');

        // QUEUE_CONNECTION=sync: the job already ran.
        $this->getJson($this->url('/b1'))->assertJsonPath('data.data.title', 'Dune Messiah')->assertJsonPath('data.change', null);
        $put = collect($this->books->requests)->last(fn ($request) => $request->method() === 'PUT');
        $this->assertNotNull($put);
        $this->assertSame([(string) $version], $put->header('If-Match'));
        $this->assertSame('Dune Messiah', $put->data()['title']);
        $this->assertArrayNotHasKey('readingTime', $put->data(), 'read-only fields are never sent');
        $this->assertSame(412, $put->data()['pages'], 'unchanged editable fields are sent as they are');
        $change = ExternalChange::query()->firstOrFail();
        $this->assertSame([$change->request_id], $put->header('X-Request-Id'));
        $this->assertDatabaseHas('audit_log', ['event' => 'external_source.change_done']);
    }

    /** @return array<string, array{string}> */
    public static function jsonShapes(): array
    {
        return [
            'empty object' => ['{"options":{}}'],
            'keys that count from 0' => ['{"0":"a","1":"b"}'],
            'empty object as the value' => ['{}'],
            'empty list' => ['[]'],
            'list of objects' => ['[{"a":" x "},{}]'],
        ];
    }

    #[DataProvider('jsonShapes')]
    public function test_a_json_field_keeps_its_shape(string $json): void
    {
        $this->books->put('books', 'b4', ['title' => 'Vorm', 'extra' => json_decode($json)]);
        $this->resync();
        $shown = json_decode((string) $this->getJson($this->url('/b4'))->assertOk()->getContent());
        $this->assertSame($json, json_encode(data_get($shown, 'data.data.extra')));

        // Untouched: it goes back to the source with the other fields.
        $this->putJson($this->url('/b4'), ['data' => ['title' => 'Vorm 2'], 'version' => $this->version('b4')])->assertAccepted();
        $this->assertStringContainsString('"extra":'.$json, $this->lastWrite());

        // Typed in the form: also stored with the change and sent as it was typed.
        $this->putJson($this->url('/b4'), ['data' => ['extra' => ['before' => json_decode($json)]], 'version' => $this->version('b4')])->assertAccepted();
        $this->assertStringContainsString('"extra":{"before":'.$json.'}', $this->lastWrite());
    }

    public function test_an_empty_object_instead_of_an_empty_list_is_a_change(): void
    {
        $this->books->put('books', 'b4', ['title' => 'Vorm', 'extra' => []]);
        $this->resync();
        $this->putJson($this->url('/b4'), ['data' => ['extra' => []], 'version' => $this->version('b4')])->assertUnprocessable();
        $this->putJson($this->url('/b4'), ['data' => ['extra' => new stdClass], 'version' => $this->version('b4')])->assertAccepted();
        $this->assertStringContainsString('"extra":{}', $this->lastWrite());
    }

    private function lastWrite(): string
    {
        $put = collect($this->books->requests)->last(fn ($request) => $request->method() === 'PUT');
        $this->assertNotNull($put);

        return $put->body();
    }

    public function test_conflict_keeps_the_change_and_mirrors_the_current_version(): void
    {
        $version = $this->version('b1');
        $this->books->put('books', 'b1', ['title' => 'Elders gewijzigd', 'pages' => 500, 'status' => 'read', 'notes' => 'Woestijn']);

        // The form sends the whole record as the owner saw it; only the title was changed.
        $this->putJson($this->url('/b1'), ['data' => ['title' => 'Mijn versie', 'pages' => 412, 'status' => 'read', 'notes' => 'Woestijn'], 'version' => $version])->assertAccepted();

        $this->getJson($this->url('/b1'))
            ->assertJsonPath('data.data.title', 'Elders gewijzigd')
            ->assertJsonPath('data.change.status', 'conflict')
            ->assertJsonPath('data.change.error', 'version_conflict')
            ->assertJsonPath('data.change.payload.title', 'Mijn versie');

        // Another edit waits until the conflict is resolved.
        $this->putJson($this->url('/b1'), ['data' => ['title' => 'Nog een'], 'version' => $version])->assertConflict();

        // Retry: deliberately over the newest version.
        $changeId = $this->getJson("/api/external-sources/{$this->source->id}/changes")->assertOk()->assertJsonPath('data.0.collection', 'books')->json('data.0.id');
        $this->assertIsString($changeId);
        $this->postJson("/api/external-sources/{$this->source->id}/changes/{$changeId}/retry")->assertAccepted();
        // The owner's title wins; the other side's newer page count stays.
        $this->getJson($this->url('/b1'))->assertJsonPath('data.data.title', 'Mijn versie')->assertJsonPath('data.data.pages', 500)->assertJsonPath('data.change', null);
    }

    public function test_retry_checks_the_source_and_collection_again_and_is_audited(): void
    {
        $version = $this->version('b1');
        $this->books->put('books', 'b1', ['title' => 'Elders gewijzigd']);
        $this->putJson($this->url('/b1'), ['data' => ['title' => 'Mijn versie'], 'version' => $version])->assertAccepted();
        $change = ExternalChange::query()->firstOrFail();
        $retry = "/api/external-sources/{$this->source->id}/changes/{$change->id}/retry";

        DB::table('external_sources')->where('id', $this->source->id)->update(['enabled' => false]);
        $this->postJson($retry)->assertUnprocessable()->assertJsonValidationErrors('enabled');

        DB::table('external_sources')->where('id', $this->source->id)->update(['enabled' => true]);
        DB::table('external_collections')->where('id', $change->collection_id)->update(['meta' => DB::raw("jsonb_set(meta, '{writable}', 'false')")]);
        $this->postJson($retry)->assertStatus(405);
        $this->assertSame('conflict', ExternalChange::query()->findOrFail($change->id)->status->value);

        DB::table('external_collections')->where('id', $change->collection_id)->update(['meta' => DB::raw("jsonb_set(meta, '{writable}', 'true')")]);
        $this->postJson($retry)->assertAccepted()->assertJsonPath('data.collection', 'books');
        $this->assertDatabaseHas('audit_log', ['event' => 'external_source.change_retried']);
    }

    public function test_record_version_sort_uses_a_name_no_field_can_have(): void
    {
        $this->getJson($this->url('?sort=_version&dir=asc'))->assertOk();
        // "version" is an ordinary field name; the source's books have no such field, so it is refused.
        $this->getJson($this->url('?sort=version'))->assertUnprocessable()->assertJsonValidationErrors('sort');
    }

    public function test_an_invalid_stored_value_does_not_block_editing_another_field(): void
    {
        // The source holds a status that is not (or no longer) one of its options.
        DB::table('external_records')->where('remote_id', 'b1')->update(['data' => DB::raw("jsonb_set(data, '{status}', '\"lost\"')")]);

        $this->putJson($this->url('/b1'), ['data' => ['title' => 'Nieuwe titel', 'status' => 'lost'], 'version' => $this->version('b1')])->assertAccepted();
        // Changing that field itself is still checked.
        DB::table('external_changes')->delete();
        $this->putJson($this->url('/b1'), ['data' => ['status' => 'kwijt'], 'version' => $this->version('b1')])->assertUnprocessable()->assertJsonValidationErrors('data.status');
    }

    public function test_of_two_simultaneous_retries_only_one_sends_the_change(): void
    {
        Queue::fake();
        $this->books->put('books', 'b1', ['title' => 'Elders gewijzigd']);
        DB::table('external_changes')->delete();
        $this->putJson($this->url('/b1'), ['data' => ['title' => 'Mijn versie'], 'version' => $this->version('b1')])->assertAccepted();
        DB::table('external_changes')->update(['status' => 'failed']);
        // Both requests read the change before either saved it.
        $first = ExternalChange::query()->firstOrFail();
        $second = ExternalChange::query()->firstOrFail();
        $queue = app(ChangeQueue::class);

        $queue->retry($first, null, null);
        try {
            $queue->retry($second, null, null);
            $this->fail('the second retry must be refused');
        } catch (ConflictHttpException) {
            Queue::assertPushed(SendExternalChangeJob::class, 2); // the original send and one retry
        }
    }

    public function test_dismissing_a_conflict_keeps_the_source_version(): void
    {
        $version = $this->version('b1');
        $this->books->put('books', 'b1', ['title' => 'Elders gewijzigd']);
        $this->putJson($this->url('/b1'), ['data' => ['title' => 'Mijn versie'], 'version' => $version])->assertAccepted();
        $changeId = ExternalChange::query()->firstOrFail()->id;

        $this->deleteJson("/api/external-sources/{$this->source->id}/changes/{$changeId}")->assertNoContent();

        $this->getJson($this->url('/b1'))->assertJsonPath('data.data.title', 'Elders gewijzigd')->assertJsonPath('data.change', null);
        $this->assertDatabaseHas('audit_log', ['event' => 'external_source.change_dismissed']);
    }

    public function test_a_pending_change_cannot_be_dismissed_or_retried(): void
    {
        Queue::fake();
        $this->putJson($this->url('/b1'), ['data' => ['title' => 'X'], 'version' => $this->version('b1')])->assertAccepted();
        Queue::assertPushed(SendExternalChangeJob::class);
        $changeId = ExternalChange::query()->firstOrFail()->id;

        $this->deleteJson("/api/external-sources/{$this->source->id}/changes/{$changeId}")->assertConflict();
        $this->postJson("/api/external-sources/{$this->source->id}/changes/{$changeId}/retry")->assertConflict();
        $this->getJson($this->url('/b1'))->assertJsonPath('data.change.status', 'pending');

        // Just under the limit it is still treated as on its way.
        DB::table('external_changes')->update(['updated_at' => now()->subMinutes(9)]);
        $this->postJson("/api/external-sources/{$this->source->id}/changes/{$changeId}/retry")->assertConflict();

        // A pending change older than 10 minutes counts as stuck (its job died) and may be retried.
        $oldRequestId = ExternalChange::query()->findOrFail($changeId)->request_id;
        DB::table('external_changes')->update(['updated_at' => now()->subMinutes(11)]);
        $this->postJson("/api/external-sources/{$this->source->id}/changes/{$changeId}/retry")->assertAccepted();

        // The job of the earlier attempt may still turn up; it must not send the change a second time.
        $this->books->requests = [];
        app(ChangeSender::class)->send($changeId, $oldRequestId);
        $this->assertSame([], $this->books->requests);
        $this->getJson($this->url('/b1'))->assertJsonPath('data.change.status', 'pending');
    }

    public function test_search_looks_at_values_not_field_names(): void
    {
        $this->getJson($this->url('?q=title'))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($this->url('?q=woestijn'))->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_saving_without_changes_queues_nothing(): void
    {
        $this->putJson($this->url('/b1'), ['data' => ['title' => 'Dune'], 'version' => $this->version('b1')])
            ->assertUnprocessable()->assertJsonValidationErrors('data');
        $this->assertSame(0, ExternalChange::query()->count());
    }

    public function test_a_switched_off_source_takes_no_writes(): void
    {
        DB::table('external_sources')->where('id', $this->source->id)->update(['enabled' => false]);
        $this->putJson($this->url('/b1'), ['data' => ['title' => 'X'], 'version' => $this->version('b1')])
            ->assertUnprocessable()->assertJsonValidationErrors('enabled');
        $this->postJson($this->url(), ['data' => ['title' => 'Nieuw']])->assertUnprocessable();
        $this->assertSame(0, ExternalChange::query()->count());
    }

    public function test_the_export_order_is_the_record_id(): void
    {
        $this->getJson($this->url('?sort=_id&dir=asc'))->assertOk()
            ->assertJsonPath('data.0.remote_id', 'b1')->assertJsonPath('data.1.remote_id', 'b2')->assertJsonPath('data.2.remote_id', 'b3');
    }

    public function test_create_and_delete(): void
    {
        $this->postJson($this->url(), ['data' => ['title' => 'Nieuw boek', 'status' => 'wish']])
            ->assertAccepted()->assertJsonPath('data.action', 'create')->assertJsonPath('data.remote_id', null);
        $this->getJson($this->url('?q=nieuw boek'))->assertJsonPath('meta.total', 1);
        $this->assertNotNull(ExternalChange::query()->value('remote_id'));

        $this->deleteJson($this->url('/b2'), ['version' => $this->version('b2')])->assertAccepted();
        $this->getJson($this->url('/b2'))->assertJsonPath('data.deleted', true);
        $this->resync();
        $this->getJson($this->url('/b2'))->assertJsonPath('data.deleted', true);
        $this->putJson($this->url('/b2'), ['data' => [], 'version' => 1])->assertNotFound();
    }

    public function test_a_refusal_keeps_the_sources_message(): void
    {
        $this->postJson($this->url(), ['data' => ['title' => 'weiger']])->assertAccepted();

        $change = $this->getJson("/api/external-sources/{$this->source->id}/changes")->assertOk()->json('data.0');
        $this->assertIsArray($change);
        $this->assertSame('failed', $change['status']);
        $this->assertSame('rejected', $change['error']);
        $this->assertSame('Titel is niet toegestaan. Regel twee', $change['message']);
    }

    public function test_an_unreachable_source_fails_the_change_without_a_failed_job(): void
    {
        $this->books->failWith = 503;

        $this->putJson($this->url('/b1'), ['data' => ['title' => 'X'], 'version' => $this->version('b1')])->assertAccepted();

        $this->getJson($this->url('/b1'))->assertJsonPath('data.change.status', 'failed')->assertJsonPath('data.change.error', 'unreachable');
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidData(): array
    {
        return [
            'required missing' => [['notes' => 'x'], 'data.title'],
            'too long' => [['title' => str_repeat('a', 81)], 'data.title'],
            'below min' => [['title' => 'x', 'pages' => 0], 'data.pages'],
            'not an integer' => [['title' => 'x', 'pages' => 'veel'], 'data.pages'],
            'a number as text' => [['title' => 'x', 'pages' => '12'], 'data.pages'],
            'not an option' => [['title' => 'x', 'status' => 'kwijt'], 'data.status'],
            'not a boolean' => [['title' => 'x', 'finished' => 'ja'], 'data.finished'],
            'unknown field' => [['title' => 'x', 'onbekend' => 1], 'data'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('invalidData')]
    public function test_data_is_validated_against_meta(array $data, string $error): void
    {
        $this->postJson($this->url(), ['data' => $data])->assertUnprocessable()->assertJsonValidationErrors($error);
        $this->assertSame(0, ExternalChange::query()->count());
    }

    public function test_unknown_field_types_and_read_only_collections_cannot_be_written(): void
    {
        // `score` has a type this dashboard does not know: ignored, never sent.
        $this->putJson($this->url('/b1'), ['data' => ['score' => 5, 'title' => 'Dune 2'], 'version' => $this->version('b1')])->assertAccepted();
        $put = collect($this->books->requests)->last(fn ($request) => $request->method() === 'PUT');
        $this->assertNotNull($put);
        $this->assertArrayNotHasKey('score', $put->data());

        $authors = "/api/external-sources/{$this->source->id}/collections/authors/records";
        $this->postJson($authors, ['data' => ['name' => 'X']])->assertStatus(405);
    }

    public function test_write_endpoints_need_auth_and_2fa(): void
    {
        $this->app['auth']->forgetGuards();
        $this->putJson($this->url('/b1'), ['data' => [], 'version' => 1])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->putJson($this->url('/b1'), ['data' => [], 'version' => 1])->assertForbidden();
    }

    public function test_version_is_required_for_update_and_delete(): void
    {
        $this->putJson($this->url('/b1'), ['data' => ['title' => 'X']])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->deleteJson($this->url('/b1'))->assertUnprocessable()->assertJsonValidationErrors('version');
    }
}
