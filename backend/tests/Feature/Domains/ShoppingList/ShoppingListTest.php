<?php

namespace Tests\Feature\Domains\ShoppingList;

use App\Domains\Lists\ListItem;
use App\Domains\ShoppingList\ShoppingListCallJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The shopping list integration (ADR 0063): settings with an encrypted token, the lists and sending items, owner only.
 */
final class ShoppingListTest extends TestCase
{
    use RefreshDatabase;

    private const string TOKEN = 'sekrit-token-0123456789';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    private function confirmed(): self
    {
        return $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function connect(): void
    {
        $this->confirmed()->putJson('/api/shopping-list', ['url' => 'http://192.0.2.10:3100/', 'token' => self::TOKEN])->assertOk();
    }

    public function test_settings_are_stored_encrypted_and_the_token_never_comes_back(): void
    {
        $this->actingAs($this->owner)->getJson('/api/shopping-list')->assertOk()->assertJsonPath('data.configured', false);
        $this->actingAs($this->owner)->putJson('/api/shopping-list', ['url' => 'http://192.0.2.10:3100', 'token' => self::TOKEN])->assertStatus(423);

        $this->confirmed()->putJson('/api/shopping-list', ['url' => 'http://192.0.2.10:3100/', 'token' => self::TOKEN])->assertOk()
            ->assertJsonPath('data.configured', true)->assertJsonPath('data.url', 'http://192.0.2.10:3100')->assertJsonPath('data.token_hint', '6789')
            ->assertJsonMissingPath('data.token');
        $this->assertStringNotContainsString(self::TOKEN, (string) (is_string($stored = DB::table('app_settings')->where('key', 'shopping_list')->value('value')) ? $stored : ''));

        // A new address without a token keeps the stored token.
        $this->confirmed()->putJson('/api/shopping-list', ['url' => 'https://lijst.example.test'])->assertOk()->assertJsonPath('data.token_hint', '6789');
        $this->confirmed()->deleteJson('/api/shopping-list')->assertOk()->assertJsonPath('data.configured', false);
    }

    public function test_settings_are_validated(): void
    {
        $this->confirmed()->putJson('/api/shopping-list', ['url' => 'http://192.0.2.10:3100'])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->confirmed()->putJson('/api/shopping-list', ['url' => 'ftp://example.test', 'token' => self::TOKEN])->assertUnprocessable()->assertJsonValidationErrors('url');
        $this->confirmed()->putJson('/api/shopping-list', ['url' => 'http://user:pw@example.test', 'token' => self::TOKEN])->assertUnprocessable()->assertJsonValidationErrors('url');
        $this->confirmed()->putJson('/api/shopping-list', ['url' => 'http://192.0.2.10:3100', 'token' => 'short'])->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    /** The calls run on the queue worker (sync in tests): 202 with a token, then the result is polled. */
    /**
     * @param  TestResponse<Response>  $queued
     * @return TestResponse<Response>
     */
    private function polled(TestResponse $queued): TestResponse
    {
        $queued->assertStatus(202);
        $token = $queued->json('data.token');
        $this->assertIsString($token);

        return $this->actingAs($this->owner)->getJson('/api/shopping-list/results/'.$token);
    }

    public function test_lists_and_items_go_to_the_list_app_with_the_token(): void
    {
        $this->connect();
        Http::fake([
            'http://192.0.2.10:3100/api/integration/v1/lists' => Http::response([['entity_id' => 'todo.boodschappen', 'name' => 'Boodschappen', 'open_count' => 3]]),
            'http://192.0.2.10:3100/api/integration/v1/items' => Http::response(['list' => 'todo.boodschappen', 'added' => ['Varkensschouder'], 'reopened' => [], 'skipped' => [['name' => 'Ui', 'existing' => 'Ui (2)']], 'stores' => ['Varkensschouder (2,4 kg)' => 'Slager', 'Kip' => 'Slager', 'Ui' => 'Nettorama']]),
        ]);

        $this->polled($this->actingAs($this->owner)->postJson('/api/shopping-list/lists'))->assertOk()
            ->assertJsonPath('data.status', 'done')->assertJsonPath('data.data.0.entity_id', 'todo.boodschappen')->assertJsonPath('data.data.0.open_count', 3);
        $this->polled($this->actingAs($this->owner)->postJson('/api/shopping-list/items', [
            'list' => 'todo.boodschappen',
            'source' => 'Pulled pork',
            'items' => [['name' => 'Varkensschouder', 'quantity' => 2.4, 'unit' => 'kg'], ['name' => ' Ui ', 'quantity' => null]],
        ]))->assertOk()->assertJsonPath('data.data.added', 1)->assertJsonPath('data.data.reopened', 0)->assertJsonPath('data.data.skipped.0', 'Ui')->assertJsonPath('data.data.stores.Slager', 2)->assertJsonPath('data.data.stores.Nettorama', 1);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://192.0.2.10:3100/api/integration/v1/items'
            && $request->hasHeader('Authorization', 'Bearer '.self::TOKEN)
            && $request->hasHeader('Idempotency-Key')
            && $request['source'] === 'Pulled pork'
            && is_array($request['items']) && ($request['items'][1] ?? null) === ['name' => 'Ui', 'quantity' => null, 'unit' => null]);
    }

    public function test_the_app_container_itself_never_calls_the_list_app(): void
    {
        $this->connect();
        Http::fake();
        Queue::fake();
        $queued = $this->actingAs($this->owner)->postJson('/api/shopping-list/lists')->assertStatus(202);
        Http::assertNothingSent();
        Queue::assertPushed(ShoppingListCallJob::class);

        $token = $queued->json('data.token');
        $this->assertIsString($token);
        $this->actingAs($this->owner)->getJson('/api/shopping-list/results/'.$token)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->actingAs($this->owner)->getJson('/api/shopping-list/results/'.Str::uuid())->assertNotFound();
    }

    public function test_problems_with_the_list_app_become_a_clear_502(): void
    {
        $this->actingAs($this->owner)->postJson('/api/shopping-list/lists')->assertStatus(502)->assertJsonPath('code', 'shopping_list_unavailable');

        $this->connect();
        Http::fake(['*' => Http::response(['error' => 'unauthorized'], 401)]);
        $this->polled($this->actingAs($this->owner)->postJson('/api/shopping-list/lists'))->assertStatus(502)->assertSee('token');
        Http::fake(['*' => Http::response('', 500)]);
        $this->polled($this->actingAs($this->owner)->postJson('/api/shopping-list/items', ['list' => 'todo.x', 'items' => [['name' => 'Zout']]]))->assertStatus(502);
    }

    public function test_the_import_fetches_the_export_from_the_list_app_and_loads_it(): void
    {
        $this->connect();
        $export = ['meta' => ['soort' => 'lijstjes-export'], 'ha' => ['lists' => [['entity_id' => 'todo.boodschappen', 'name' => 'Boodschappen']], 'items' => ['todo.boodschappen' => [['uid' => 'u1', 'summary' => 'Melk', 'status' => 'needs_action', 'description' => "\u{1F3EA} Nettorama"]]]], 'data' => []];
        Http::fake(['http://192.0.2.10:3100/api/integration/v1/export' => Http::response($export)]);

        $this->polled($this->actingAs($this->owner)->postJson('/api/shopping-list/import'))->assertOk()
            ->assertJsonPath('data.status', 'done')->assertJsonCount(1, 'data.data');
        $this->assertSame(['Melk'], ListItem::query()->pluck('name')->all());
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer '.self::TOKEN));

        $this->actingAs($this->owner)->postJson('/api/shopping-list/import', ['replace' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('replace');
        $member = User::factory()->member()->withTwoFactor()->create();
        $this->actingAs($member)->postJson('/api/shopping-list/import')->assertForbidden();
    }

    public function test_an_old_list_app_without_export_says_so(): void
    {
        $this->connect();
        Http::fake(['http://192.0.2.10:3100/api/integration/v1/export' => Http::response(['error' => 'not_found'], 404)]);

        $this->polled($this->actingAs($this->owner)->postJson('/api/shopping-list/import'))->assertStatus(502)->assertJsonPath('message', fn (string $m): bool => str_contains($m, '0.15.0'));
    }

    public function test_items_are_validated_and_members_are_refused(): void
    {
        $this->connect();
        Http::fake();
        $this->actingAs($this->owner)->postJson('/api/shopping-list/items', ['list' => 'todo.x', 'items' => []])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson('/api/shopping-list/items', ['list' => 'todo.x', 'items' => [['name' => '']]])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson('/api/shopping-list/items', ['list' => 'todo.x', 'items' => [['name' => 'Zout', 'quantity' => -1]]])->assertUnprocessable();
        Http::assertNothingSent();

        $member = User::factory()->member()->withTwoFactor()->create();
        $this->actingAs($member)->getJson('/api/shopping-list')->assertForbidden();
        $this->actingAs($member)->postJson('/api/shopping-list/items', ['list' => 'todo.x', 'items' => [['name' => 'Zout']]])->assertForbidden();
    }
}
