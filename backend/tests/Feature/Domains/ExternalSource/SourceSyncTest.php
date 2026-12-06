<?php

namespace Tests\Feature\Domains\ExternalSource;

use App\Domains\ExternalSource\Client\AdminApiClient;
use App\Domains\ExternalSource\Client\SourceError;
use App\Domains\ExternalSource\Client\SourceSecrets;
use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalRecord;
use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\Sync\RecordMirror;
use App\Domains\ExternalSource\Sync\SourceSync;
use App\Domains\ExternalSource\Sync\SyncExternalSourceJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SourceSyncTest extends TestCase
{
    use ExternalSourceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSources();
    }

    private int $warnings = 0;

    /** Counts Log::warning() calls instead of mocking the facade (PHPStan-friendly). */
    private function countWarnings(): void
    {
        Log::listen(function (MessageLogged $event): void {
            if ($event->level === 'warning') {
                $this->warnings++;
            }
        });
    }

    private function warnings(): int
    {
        return $this->warnings;
    }

    private function sync(ExternalSource $source): ?SourceError
    {
        return app(SourceSync::class)->sync(ExternalSource::findForApi($source->id));
    }

    /**
     * @return array{version: int, deleted: bool, data: array<string, mixed>}
     */
    private function record(ExternalSource $source, string $collection, string $id): array
    {
        $collectionId = ExternalCollection::query()->where('source_id', $source->id)->where('name', $collection)->value('id');
        $record = ExternalRecord::query()->where('collection_id', $collectionId)->where('remote_id', $id)->firstOrFail();

        return ['version' => $record->remote_version, 'deleted' => $record->deleted, 'data' => $record->data];
    }

    public function test_syncs_meta_and_records_of_two_sources_separately(): void
    {
        $this->books->put('books', 'b1', ['title' => 'Dune', 'pages' => 412, 'unexpected' => 'weg']);
        $this->notes->put('notes', 'n1', ['text' => 'Boodschappen']);
        $books = $this->source($this->books, 'Boeken', 'boeken');
        $notes = $this->source($this->notes, 'Notities', 'notities');

        $this->assertNull($this->sync($books));
        $this->assertNull($this->sync($notes));

        $this->assertEquals(['title' => 'Dune', 'pages' => 412], $this->record($books, 'books', 'b1')['data']);
        $this->assertSame(['text' => 'Boodschappen'], $this->record($notes, 'notes', 'n1')['data']);
        $this->assertSame(['authors', 'books'], ExternalCollection::query()->where('source_id', $books->id)->orderBy('name')->pluck('name')->all());
        $this->assertSame(['notes'], ExternalCollection::query()->where('source_id', $notes->id)->pluck('name')->all());

        $fresh = ExternalSource::findForApi($books->id);
        $this->assertSame('1.0.0', $fresh->contract_version);
        $this->assertSame('fake', $fresh->app_name);
        $this->assertNotNull($fresh->last_sync_at);
        $this->assertNull($fresh->sync_error);

        // Each source got its own token; never the other one's.
        foreach ($this->books->requests as $request) {
            $this->assertSame(['Bearer '.$this->books->token], $request->header('Authorization'));
            $this->assertNotSame([], $request->header('X-Request-Id'));
        }
    }

    public function test_unknown_field_types_are_kept_read_only_and_flags_are_normalized(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->sync($source);

        $books = ExternalCollection::findActive($source->id, 'books');
        $score = collect($books->fields())->firstWhere('name', 'score');
        $this->assertIsArray($score);
        $this->assertFalse($score['known']);
        $this->assertFalse($score['editable']);

        // A read-only collection cannot be creatable, whatever it claims.
        $authors = ExternalCollection::findActive($source->id, 'authors');
        $this->assertFalse($authors->meta['creatable']);
        $this->assertFalse(collect($authors->fields())->firstWhere('name', 'name')['editable'] ?? true);
    }

    public function test_incremental_sync_applies_changes_and_tombstones(): void
    {
        $this->books->put('books', 'b1', ['title' => 'Dune']);
        $this->books->put('books', 'b2', ['title' => 'Emma']);
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->sync($source);

        $this->books->put('books', 'b1', ['title' => 'Dune (herzien)']);
        $this->books->tombstone('books', 'b2');
        $this->books->requests = [];
        $this->sync($source);

        $this->assertSame('Dune (herzien)', $this->record($source, 'books', 'b1')['data']['title']);
        $b2 = $this->record($source, 'books', 'b2');
        $this->assertTrue($b2['deleted']);
        $this->assertSame(['title' => 'Emma'], $b2['data'], 'a tombstone keeps the last known data');

        $list = collect($this->books->requests)->first(fn (mixed $request): bool => $request instanceof Request && str_contains($request->url(), '/books?'));
        $this->assertInstanceOf(Request::class, $list);
        $this->assertStringContainsString('since=', $list->url());
    }

    public function test_follows_the_cursor_across_pages(): void
    {
        for ($i = 1; $i <= 1203; $i++) {
            $this->books->items['books']["b{$i}"] = ['id' => "b{$i}", 'title' => "Boek {$i}", 'version' => 1_000 + $i, 'updatedAt' => 1_000 + $i];
        }
        $source = $this->source($this->books, 'Boeken', 'boeken');

        $this->assertNull($this->sync($source));
        $this->assertSame(1203, ExternalRecord::query()->where('source_id', $source->id)->count());
        $this->assertSame(2203, ExternalCollection::findActive($source->id, 'books')->cursor_since);
    }

    public function test_the_cursor_follows_the_sources_change_time_not_a_device_clock(): void
    {
        // A device with its clock a year ahead writes b1; its version is far in the future.
        $this->books->put('books', 'b1', ['title' => 'Van de telefoon'], 1_800_000_000_000);
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->sync($source);
        $collection = ExternalCollection::findActive($source->id, 'books');
        $this->assertLessThan(1_800_000_000_000, $collection->cursor_since);

        // A later change at the source must still come in: since follows changedAt.
        $this->books->put('books', 'b2', ['title' => 'Later toegevoegd']);
        $this->sync($source);
        $this->assertSame('Later toegevoegd', $this->record($source, 'books', 'b2')['data']['title']);
        $this->assertSame(1_800_000_000_000, ExternalRecord::query()->where('source_id', $source->id)->where('remote_id', 'b1')->value('remote_version'));

        // A device with a correct clock then edits b1: a lower version, but a later change at the source. It must land.
        $this->books->put('books', 'b1', ['title' => 'Van de laptop']);
        $this->sync($source);
        $this->assertSame('Van de laptop', $this->record($source, 'books', 'b1')['data']['title']);
        $this->assertLessThan(1_800_000_000_000, $this->record($source, 'books', 'b1')['version']);
    }

    public function test_a_run_that_started_before_the_address_changed_brings_nothing_back(): void
    {
        $this->books->put('books', 'b1', ['title' => 'Dune']);
        $loaded = $this->source($this->books, 'Boeken', 'boeken');
        // The owner points the source elsewhere while a run that loaded the old address is still queued.
        DB::table('external_sources')->where('id', $loaded->id)->update(['base_url' => 'https://elders.example.test']);

        $this->assertNull(app(SourceSync::class)->sync($loaded));
        $this->assertSame(0, ExternalCollection::query()->where('source_id', $loaded->id)->count());
        $fresh = ExternalSource::findForApi($loaded->id);
        $this->assertNull($fresh->app_name);
        $this->assertNull($fresh->sync_attempted_at);
    }

    public function test_an_older_version_never_overwrites_a_newer_one(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->books->items['books']['b1'] = ['id' => 'b1', 'title' => 'Nieuw', 'version' => 500, 'updatedAt' => 500];
        $this->sync($source);
        $this->books->items['books']['b1'] = ['id' => 'b1', 'title' => 'Oud', 'version' => 400, 'updatedAt' => 400];
        ExternalCollection::query()->where('source_id', $source->id)->update(['cursor_since' => null]);
        $this->sync($source);

        $this->assertSame('Nieuw', $this->record($source, 'books', 'b1')['data']['title']);
    }

    public function test_a_failing_source_does_not_affect_the_other(): void
    {
        $this->countWarnings();
        $this->notes->put('notes', 'n1', ['text' => 'Blijft werken']);
        $books = $this->source($this->books, 'Boeken', 'boeken');
        $notes = $this->source($this->notes, 'Notities', 'notities');
        $this->books->failWith = 500;

        $this->assertSame(SourceError::Unreachable, $this->sync($books));
        $this->assertNull($this->sync($notes));

        $this->assertSame(SourceError::Unreachable, ExternalSource::findForApi($books->id)->sync_error);
        $this->assertNull(ExternalSource::findForApi($books->id)->last_sync_at);
        $this->assertNull(ExternalSource::findForApi($notes->id)->sync_error);
        $this->assertSame(1, ExternalRecord::query()->where('source_id', $notes->id)->count());
        $this->assertSame(1, $this->warnings());
    }

    /**
     * @return array<string, array{int, SourceError}>
     */
    public static function statusCodes(): array
    {
        return [
            'unauthorized' => [401, SourceError::Unauthorized],
            'forbidden' => [403, SourceError::Forbidden],
            'hidden api' => [404, SourceError::NotFound],
            'rate limited' => [429, SourceError::RateLimited],
            'server error' => [503, SourceError::Unreachable],
            'odd status' => [418, SourceError::InvalidResponse],
        ];
    }

    #[DataProvider('statusCodes')]
    public function test_http_errors_become_codes(int $status, SourceError $error): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->books->failWith = $status;

        $this->assertSame($error, $this->sync($source));
    }

    public function test_missing_secret_is_a_quiet_setting_problem(): void
    {
        $this->countWarnings();
        $source = $this->source($this->books, 'Boeken', 'boeken', withSecret: false);

        $this->assertSame(SourceError::NoSecret, $this->sync($source));
        $this->assertSame([], $this->books->requests);
        $this->assertSame(0, $this->warnings());
    }

    public function test_cloudflare_access_service_token_is_sent_when_both_halves_exist(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->secret('boeken', $this->books->token, 'id.access', 'geheim');

        $this->sync($source);

        $this->assertSame(['id.access'], $this->books->requests[0]->header('CF-Access-Client-Id'));
        $this->assertSame(['geheim'], $this->books->requests[0]->header('CF-Access-Client-Secret'));
    }

    public function test_unsupported_major_contract_is_refused(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->books->contractVersion = '2.0.0';

        $this->assertSame(SourceError::UnsupportedContract, $this->sync($source));
        $this->assertSame(0, ExternalCollection::query()->where('source_id', $source->id)->count());
    }

    public function test_a_minor_contract_bump_with_a_new_collection_just_works(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->books->contractVersion = '1.3.0';
        $this->books->collections[] = ['name' => 'shelves', 'label' => 'Planken', 'newFlag' => true, 'fields' => [['name' => 'name', 'label' => 'Naam', 'type' => 'text', 'color' => 'rood']]];

        $this->assertNull($this->sync($source));
        $this->assertSame('1.3.0', ExternalCollection::findActive($source->id, 'shelves')->contract_version);
    }

    public function test_a_new_field_in_an_existing_collection_is_filled_in_for_old_records(): void
    {
        $this->books->put('books', 'b1', ['title' => 'Dune', 'isbn' => '978-0441013593']);
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->sync($source);
        $this->assertArrayNotHasKey('isbn', $this->record($source, 'books', 'b1')['data']);

        // A minor bump adds the field; b1 itself did not change at the source.
        $this->books->contractVersion = '1.1.0';
        $fields = $this->books->collections[0]['fields'];
        $this->assertIsArray($fields);
        $fields[] = ['name' => 'isbn', 'label' => 'ISBN', 'type' => 'text', 'editable' => true];
        $this->books->collections[0]['fields'] = $fields;
        $this->assertNull($this->sync($source));
        $this->assertSame('978-0441013593', $this->record($source, 'books', 'b1')['data']['isbn']);
    }

    public function test_invalid_meta_is_refused_and_nothing_changes(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->books->collections[] = ['name' => 'kapot', 'label' => 'Kapot', 'fields' => [['name' => 'x', 'label' => 'X', 'type' => 'enum']]];

        $this->assertSame(SourceError::InvalidResponse, $this->sync($source));
        $this->assertSame(0, ExternalCollection::query()->where('source_id', $source->id)->count());
    }

    public function test_a_collection_gone_from_meta_is_hidden_and_returns_with_its_records(): void
    {
        $this->books->put('authors', 'a1', ['name' => 'Herbert']);
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $this->sync($source);
        $authors = $this->books->collections[1];

        $this->books->collections = [$this->books->collections[0]];
        $this->sync($source);
        $this->assertNotNull(ExternalCollection::query()->where('source_id', $source->id)->where('name', 'authors')->value('removed_at'));

        $this->books->collections[] = $authors;
        $this->sync($source);
        $this->assertNull(ExternalCollection::query()->where('source_id', $source->id)->where('name', 'authors')->value('removed_at'));
        $this->assertSame('Herbert', $this->record($source, 'authors', 'a1')['data']['name']);
    }

    public function test_a_version_sent_as_text_is_a_contract_error(): void
    {
        $this->books->items['books']['b1'] = ['id' => 'b1', 'title' => 'Dune', 'version' => '123', 'changedAt' => 5];
        $source = $this->source($this->books, 'Boeken', 'boeken');

        $this->assertSame(SourceError::InvalidResponse, $this->sync($source));
        $this->assertSame(0, ExternalRecord::query()->where('source_id', $source->id)->count());
    }

    public function test_a_field_limit_sent_as_text_is_a_contract_error(): void
    {
        $original = $this->books->collections;
        foreach (['maxLength' => '200', 'min' => '1'] as $key => $text) {
            $collection = $original[0];
            $fields = $collection['fields'];
            $this->assertIsArray($fields);
            $first = $fields[0];
            $this->assertIsArray($first);
            $first[$key] = $text;
            $fields[0] = $first;
            $collection['fields'] = $fields;
            $this->books->collections = [$collection, ...array_slice($original, 1)];
            $source = $this->source($this->books, 'Boeken '.$key, 'boeken-'.strtolower($key));

            $this->assertSame(SourceError::InvalidResponse, $this->sync($source), $key);
        }
    }

    public function test_a_run_past_its_time_budget_stops_and_the_next_run_continues(): void
    {
        $this->books->put('books', 'b9', ['title' => 'Nieuw']);
        $this->books->put('authors', 'a1', ['name' => 'Herbert']);
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $outOfTime = new SourceSync(app(AdminApiClient::class), app(SourceSecrets::class), app(RecordMirror::class), budgetSeconds: 0);

        $this->assertNull($outOfTime->sync(ExternalSource::findForApi($source->id)));
        $this->assertSame(0, ExternalRecord::query()->where('source_id', $source->id)->count());
        $this->assertNotNull(ExternalSource::findForApi($source->id)->sync_attempted_at, 'the run is still recorded');

        $this->assertNull($this->sync($source));
        $this->assertSame('Herbert', $this->record($source, 'authors', 'a1')['data']['name']);
    }

    public function test_invalid_items_fail_that_collection_only(): void
    {
        $this->books->items['books']['b1'] = ['id' => 'b1', 'title' => 'Zonder versie'];
        $this->books->put('authors', 'a1', ['name' => 'Herbert']);
        $source = $this->source($this->books, 'Boeken', 'boeken');

        $this->assertSame(SourceError::InvalidResponse, $this->sync($source));
        $this->assertSame('Herbert', $this->record($source, 'authors', 'a1')['data']['name']);
    }

    public function test_redirects_are_not_followed(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        Http::fake(['https://omleiding.example/*' => Http::response([], 200)]);
        $this->books->failWith = 302;

        $this->assertSame(SourceError::InvalidResponse, $this->sync($source));
    }

    public function test_command_queues_one_job_per_enabled_source(): void
    {
        Queue::fake();
        $books = $this->source($this->books, 'Boeken', 'boeken');
        $notes = $this->source($this->notes, 'Notities', 'notities');
        $notes->enabled = false;
        $notes->save();

        $command = $this->artisan('external-sources:sync');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertSuccessful()->run();

        Queue::assertPushed(SyncExternalSourceJob::class, 1);
        Queue::assertPushed(SyncExternalSourceJob::class, fn (SyncExternalSourceJob $job): bool => $job->sourceId === $books->id);
    }

    public function test_job_skips_a_disabled_source(): void
    {
        $source = $this->source($this->books, 'Boeken', 'boeken');
        $source->enabled = false;
        $source->save();

        SyncExternalSourceJob::dispatchSync($source->id);

        $this->assertSame([], $this->books->requests);
    }
}
