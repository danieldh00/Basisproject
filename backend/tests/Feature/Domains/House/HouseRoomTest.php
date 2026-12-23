<?php

namespace Tests\Feature\Domains\House;

use App\Domains\House\HouseRoom;
use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** The lifelike room (ADR 0092): owner only, encrypted, and shown once all of its parts are there. */
final class HouseRoomTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost', 'Accept' => 'application/json']);
    }

    public function test_only_the_owner_with_2fa_reads_or_changes_the_room(): void
    {
        $part = '/api/house/room/shared?revision='.self::revision('a');
        $this->getJson('/api/house/room')->assertUnauthorized();
        $this->getJson($part)->assertUnauthorized();
        $this->upload('a', 'shared')->assertUnauthorized();
        $this->deleteJson('/api/house/room')->assertUnauthorized();

        $this->actingAs(User::factory()->withTwoFactor()->create(['role' => UserRole::Member]));
        $this->getJson('/api/house/room')->assertForbidden();
        $this->getJson($part)->assertForbidden();
        $this->upload('a', 'shared')->assertForbidden();
        $this->deleteJson('/api/house/room')->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/house/room')->assertForbidden();
    }

    public function test_changing_needs_a_password_confirmation(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $this->upload('a', 'shared')->assertStatus(423);
        $this->deleteJson('/api/house/room')->assertStatus(423);
    }

    public function test_a_room_shows_once_it_is_whole_and_the_older_one_stays_until_then(): void
    {
        $this->confirmedOwner();
        $this->getJson('/api/house/room')->assertOk()->assertExactJson(['data' => null]);
        $this->upload('a', 'shared')->assertOk()->assertExactJson(['data' => null]);
        $this->upload('a', 'phone')->assertOk();
        $this->upload('a', 'desktop')->assertOk()->assertJsonPath('data.revision', self::revision('a'))->assertJsonPath('data.bytes.phone', strlen(self::bytes('a', 'phone')));
        $this->assertDatabaseHas('audit_log', ['event' => 'house.room_saved']);

        // Half of the next one: the page keeps the first.
        $this->upload('b', 'shared')->assertOk()->assertJsonPath('data.revision', self::revision('a'));
        // A file that was given up makes way for the next.
        $this->upload('c', 'shared')->assertOk()->assertJsonPath('data.revision', self::revision('a'));
        $this->assertDatabaseMissing('house_room_files', ['revision' => self::revision('b')]);
        $this->upload('c', 'phone')->assertOk();
        $this->upload('c', 'desktop')->assertOk()->assertJsonPath('data.revision', self::revision('c'));
        $this->assertDatabaseCount('house_room_files', 3);

        $this->deleteJson('/api/house/room')->assertOk()->assertExactJson(['data' => null]);
        $this->assertDatabaseCount('house_room_files', 0);
    }

    public function test_a_part_comes_back_as_it_was_and_is_stored_encrypted(): void
    {
        $this->confirmedOwner();
        $this->upload('a', 'shared')->assertOk();
        $answer = $this->get('/api/house/room/shared?revision='.self::revision('a'))->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(self::bytes('a', 'shared'), $answer->getContent());
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));
        $stored = DB::table('house_room_files')->value('content');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString(base64_encode(HouseRoom::MARK), $stored);

        $this->getJson('/api/house/room/phone?revision='.self::revision('a'))->assertNotFound();
        $this->getJson('/api/house/room/shared?revision='.self::revision('b'))->assertNotFound();
        $this->getJson('/api/house/room/other?revision='.self::revision('a'))->assertNotFound();
        $this->getJson('/api/house/room/shared')->assertUnprocessable()->assertJsonValidationErrors('revision');
    }

    public function test_something_else_than_a_room_is_refused(): void
    {
        $this->confirmedOwner();
        $this->post('/api/house/room/shared', ['revision' => self::revision('a'), 'file' => UploadedFile::fake()->createWithContent('x', '<html></html>')])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->post('/api/house/room/shared', ['revision' => 'nee', 'file' => UploadedFile::fake()->createWithContent('x', HouseRoom::MARK)])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->post('/api/house/room/shared', ['revision' => self::revision('a'), 'file' => UploadedFile::fake()->create('x', HouseRoom::MAX_KILOBYTES + 1)])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('house_room_files', 0);
    }

    /**
     * @return TestResponse<Response>
     */
    private function upload(string $name, string $part): TestResponse
    {
        return $this->post('/api/house/room/'.$part, ['revision' => self::revision($name), 'file' => UploadedFile::fake()->createWithContent('kamer.bin', self::bytes($name, $part))]);
    }

    private static function revision(string $name): string
    {
        return hash('sha256', $name);
    }

    private static function bytes(string $name, string $part): string
    {
        return HouseRoom::MARK."\x00\xff".$name.$part;
    }

    private function confirmedOwner(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create())->withSession(['auth.password_confirmed_at' => time()]);
    }
}
