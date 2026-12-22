<?php

namespace Tests\Feature\Domains\Lists;

use App\Domains\Lists\Cast;
use App\Domains\Lists\ListImporter;
use App\Domains\Lists\ListItem;
use App\Domains\Lists\TodoList;
use App\Domains\Pwa\PwaSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Lists (Lijstjes, ADR 0073): the offline write queue, rights per list, shops and the ingredients of a recipe.
 */
final class ListsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     * @return list<array<mixed>>
     */
    private function rows(TestResponse $response, string $path): array
    {
        $value = $response->json($path);
        $this->assertIsArray($value);

        return array_values(array_filter($value, 'is_array'));
    }

    /**
     * @param  list<array<string, mixed>>  $mutations
     * @return TestResponse<JsonResponse>
     */
    private function sync(User $user, array $mutations): TestResponse
    {
        $withIds = [];
        foreach ($mutations as $m) {
            $withIds[] = ['id' => (string) Str::uuid()] + $m;
        }

        return $this->actingAs($user)->postJson('/api/lists/sync', ['mutations' => $withIds]);
    }

    private function createList(User $user, string $name = 'Boodschappen'): string
    {
        $id = (string) Str::uuid();
        $this->sync($user, [['type' => 'create_list', 'list_id' => $id, 'name' => $name]])->assertOk();

        return $id;
    }

    public function test_items_are_added_ticked_edited_and_cleared_through_the_queue(): void
    {
        $list = $this->createList($this->owner);
        $melk = (string) Str::uuid();
        $brood = (string) Str::uuid();
        $response = $this->sync($this->owner, [
            ['type' => 'add_item', 'item_id' => $melk, 'list_id' => $list, 'name' => 'Melk'],
            ['type' => 'add_item', 'item_id' => $brood, 'list_id' => $list, 'name' => 'Brood', 'note' => 'volkoren', 'due_date' => '2026-12-24'],
            ['type' => 'update_item', 'item_id' => $melk, 'status' => 'done'],
        ]);
        $response->assertOk()->assertJsonPath('results.0.status', 'ok')->assertJsonPath('data.lists.0.open_count', 1)->assertJsonPath('data.lists.0.done_count', 1);
        $items = $this->rows($response, "data.items.{$list}");
        $this->assertSame(['Melk', 'Brood'], array_column($items, 'name'));
        $this->assertSame('done', $items[0]['status']);
        $this->assertNotNull($items[0]['completed_at']);
        $this->assertSame('2026-12-24', $items[1]['due_date']);

        // Reopen, then clear what is ticked.
        $this->sync($this->owner, [['type' => 'update_item', 'item_id' => $melk, 'status' => 'open'], ['type' => 'update_item', 'item_id' => $brood, 'status' => 'done']])->assertOk();
        $this->sync($this->owner, [['type' => 'clear_completed', 'list_id' => $list]])->assertOk()->assertJsonPath('data.lists.0.done_count', 0)->assertJsonPath('data.lists.0.open_count', 1);
        $this->assertSame(1, ListItem::query()->where('list_id', $list)->count());
    }

    public function test_a_repeated_mutation_changes_nothing_twice(): void
    {
        $list = $this->createList($this->owner);
        $mutation = ['id' => (string) Str::uuid(), 'type' => 'add_item', 'item_id' => (string) Str::uuid(), 'list_id' => $list, 'name' => 'Eieren'];
        $this->actingAs($this->owner)->postJson('/api/lists/sync', ['mutations' => [$mutation]])->assertOk();
        // The phone never saw the answer and sends it again; even with a new item id nothing is added: the mutation id is the key.
        $again = $this->actingAs($this->owner)->postJson('/api/lists/sync', ['mutations' => [['item_id' => (string) Str::uuid()] + $mutation]])->assertOk();
        $again->assertJsonPath('results.0.status', 'ok');
        $this->assertSame(1, ListItem::query()->where('list_id', $list)->count());
    }

    public function test_two_phones_editing_different_fields_do_not_overwrite_each_other(): void
    {
        $list = $this->createList($this->owner);
        $item = (string) Str::uuid();
        $this->sync($this->owner, [['type' => 'add_item', 'item_id' => $item, 'list_id' => $list, 'name' => 'Wortel']])->assertOk();
        $this->sync($this->owner, [['type' => 'update_item', 'item_id' => $item, 'name' => 'Wortelen']])->assertOk();
        $this->sync($this->owner, [['type' => 'update_item', 'item_id' => $item, 'store' => 'Slager']])->assertOk();
        $row = ListItem::query()->findOrFail($item);
        $this->assertSame(['Wortelen', 'Slager', 3], [$row->name, $row->store_name, $row->version]);
    }

    public function test_a_mutation_on_something_that_is_gone_is_dropped_not_stuck(): void
    {
        $list = $this->createList($this->owner);
        $this->sync($this->owner, [
            ['type' => 'update_item', 'item_id' => (string) Str::uuid(), 'status' => 'done'],
            ['type' => 'add_item', 'item_id' => (string) Str::uuid(), 'list_id' => (string) Str::uuid(), 'name' => 'Melk'],
            ['type' => 'nonsense'],
        ])->assertOk()->assertJsonPath('results.0.status', 'dropped')->assertJsonPath('results.1.status', 'dropped')->assertJsonPath('results.2.status', 'dropped');
        $this->assertSame(0, ListItem::query()->where('list_id', $list)->count());
    }

    public function test_items_move_between_their_neighbours(): void
    {
        $list = $this->createList($this->owner);
        [$a, $b, $c] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
        $this->sync($this->owner, array_map(static fn (string $id, string $name): array => ['type' => 'add_item', 'item_id' => $id, 'list_id' => $list, 'name' => $name], [$a, $b, $c], ['A', 'B', 'C']))->assertOk();
        $this->sync($this->owner, [['type' => 'move_item', 'item_id' => $c, 'after_id' => $a]])->assertOk();
        $this->assertSame(['A', 'C', 'B'], ListItem::query()->where('list_id', $list)->orderBy('position')->pluck('name')->all());
        $this->sync($this->owner, [['type' => 'move_item', 'item_id' => $b]])->assertOk();
        $this->assertSame(['B', 'A', 'C'], ListItem::query()->where('list_id', $list)->orderBy('position')->pluck('name')->all());
    }

    public function test_a_list_is_private_until_it_is_shared(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        $list = $this->createList($this->owner);
        $this->sync($this->owner, [['type' => 'add_item', 'item_id' => (string) Str::uuid(), 'list_id' => $list, 'name' => 'Melk']])->assertOk();

        $this->actingAs($member)->getJson('/api/lists/content')->assertOk()->assertJsonCount(0, 'data.lists');
        $this->sync($member, [['type' => 'add_item', 'item_id' => (string) Str::uuid(), 'list_id' => $list, 'name' => 'Brood']])->assertJsonPath('results.0.status', 'dropped');
        $this->actingAs($member)->putJson("/api/lists/{$list}/members", ['user_ids' => [$member->id]])->assertForbidden();

        $this->actingAs($this->owner)->putJson("/api/lists/{$list}/members", ['user_ids' => [$member->id]])->assertOk()->assertJsonPath('data.lists.0.shared_with.0', $member->id);
        $this->actingAs($member)->getJson('/api/lists/content')->assertOk()->assertJsonCount(1, 'data.lists')->assertJsonPath('data.lists.0.can_manage', false);
        $this->sync($member, [['type' => 'add_item', 'item_id' => (string) Str::uuid(), 'list_id' => $list, 'name' => 'Brood']])->assertJsonPath('results.0.status', 'ok');
        // A member cannot delete a list that is not theirs.
        $this->sync($member, [['type' => 'delete_list', 'list_id' => $list]])->assertJsonPath('results.0.status', 'dropped');
        $this->assertTrue(TodoList::query()->whereKey($list)->exists());
    }

    public function test_the_owner_shares_all_lists_by_default_also_new_ones(): void
    {
        $partner = User::factory()->member()->withTwoFactor()->create();
        $other = User::factory()->member()->withTwoFactor()->create();
        $first = $this->createList($this->owner, 'Boodschappen');
        $this->createList($other, 'Privé');

        $this->actingAs($partner)->putJson('/api/lists/sharing', ['user_ids' => [$partner->id]])->assertForbidden();
        $this->actingAs($this->owner)->putJson('/api/lists/sharing', ['user_ids' => 'x'])->assertUnprocessable();
        $this->actingAs($this->owner)->putJson('/api/lists/sharing', ['user_ids' => [$partner->id]])->assertOk();
        $people = $this->rows($this->actingAs($this->owner)->getJson('/api/lists/people')->assertOk(), 'data');
        $this->assertSame([$partner->id], array_column(array_filter($people, static fn (array $row): bool => $row['all_lists'] === true), 'id'));

        $second = $this->createList($this->owner, 'Klussen');
        $this->createList($other, 'Ook privé');
        $seen = array_column($this->rows($this->actingAs($partner)->getJson('/api/lists/content')->assertOk(), 'data.lists'), 'id');
        $this->assertEqualsCanonicalizing([$first, $second], $seen, 'all lists of the owner, none of another account');
        $item = (string) Str::uuid();
        $this->sync($partner, [
            ['type' => 'add_item', 'item_id' => $item, 'list_id' => $second, 'name' => 'Verf'],
            ['type' => 'update_item', 'item_id' => $item, 'status' => 'done'],
        ])->assertJsonPath('results.0.status', 'ok')->assertJsonPath('results.1.status', 'ok');

        // One list can still be taken back, and switching the default off only stops new lists.
        $this->actingAs($this->owner)->putJson("/api/lists/{$first}/members", ['user_ids' => []])->assertOk();
        $this->actingAs($this->owner)->putJson('/api/lists/sharing', ['user_ids' => []])->assertOk();
        $this->createList($this->owner, 'Verrassing');
        $this->actingAs($partner)->getJson('/api/lists/content')->assertOk()->assertJsonCount(1, 'data.lists')->assertJsonPath('data.lists.0.id', $second);
    }

    public function test_a_member_cannot_touch_the_list_of_another_member(): void
    {
        $other = User::factory()->member()->withTwoFactor()->create();
        $mine = User::factory()->member()->withTwoFactor()->create();
        $list = $this->createList($other, 'Privé');
        $this->actingAs($mine)->putJson("/api/lists/{$list}/settings", ['templates_enabled' => true, 'stores_enabled' => true])->assertNotFound();
        $this->actingAs($mine)->postJson("/api/lists/{$list}/stores", ['name' => 'Jumbo'])->assertNotFound();
        $this->actingAs($mine)->getJson('/api/lists/people')->assertForbidden();
    }

    public function test_settings_always_carry_both_switches(): void
    {
        $list = $this->createList($this->owner);
        $this->actingAs($this->owner)->putJson("/api/lists/{$list}/settings", ['stores_enabled' => true])->assertUnprocessable();
        $this->actingAs($this->owner)->putJson("/api/lists/{$list}/settings", ['templates_enabled' => false, 'stores_enabled' => true])->assertOk()
            ->assertJsonPath('data.lists.0.stores_enabled', true)->assertJsonPath('data.lists.0.templates_enabled', false);
    }

    public function test_shops_are_unique_without_regard_to_case_and_items_keep_their_label(): void
    {
        $list = $this->createList($this->owner);
        $this->actingAs($this->owner)->postJson("/api/lists/{$list}/stores", ['name' => 'Slager'])->assertCreated();
        $shops = $this->rows($this->actingAs($this->owner)->postJson("/api/lists/{$list}/stores", ['name' => 'slager'])->assertCreated(), "data.stores.{$list}");
        $this->assertCount(1, $shops);

        $item = (string) Str::uuid();
        $this->sync($this->owner, [['type' => 'add_item', 'item_id' => $item, 'list_id' => $list, 'name' => 'Gehakt', 'store' => 'slager']])->assertOk();
        $this->assertSame('Slager', ListItem::query()->findOrFail($item)->store_name, 'the spelling of the list shop wins');

        $this->actingAs($this->owner)->deleteJson("/api/lists/{$list}/stores/".Cast::string($shops[0]['id']))->assertOk()->assertJsonCount(0, 'data.stores');
        $this->assertSame('Slager', ListItem::query()->findOrFail($item)->store_name);
        // The shop is remembered for the next time the name is typed.
        $this->assertSame('Slager', DB::table('list_products')->where('list_id', $list)->value('store_name'));
    }

    public function test_templates_and_the_order_of_lists(): void
    {
        $a = $this->createList($this->owner, 'A');
        $b = $this->createList($this->owner, 'B');
        $this->actingAs($this->owner)->putJson('/api/lists/order', ['ids' => [$b, $a]])->assertOk()->assertJsonPath('data.lists.0.name', 'B');
        $made = $this->actingAs($this->owner)->postJson("/api/lists/{$a}/templates", ['name' => 'Pasta-avond', 'items' => ['Spaghetti', 'Gehakt']])->assertCreated();
        $this->assertSame(['Spaghetti', 'Gehakt'], $made->json("data.templates.{$a}.0.items"));
        $this->actingAs($this->owner)->deleteJson("/api/lists/{$a}/templates/".Cast::string($made->json("data.templates.{$a}.0.id")))->assertOk();
        $this->assertSame(0, DB::table('list_template_items')->count());
    }

    public function test_ingredients_are_added_once_and_a_ticked_one_comes_back(): void
    {
        $list = $this->createList($this->owner);
        foreach (['Saleh', 'Slager', 'Nettorama'] as $shop) {
            $this->actingAs($this->owner)->postJson("/api/lists/{$list}/stores", ['name' => $shop])->assertCreated();
        }
        $payload = ['source' => 'Kip tikka', 'items' => [
            ['name' => 'Kipdijen', 'quantity' => 500, 'unit' => 'g'],
            ['name' => 'Ui', 'quantity' => 2, 'unit' => 'stuks'],
            ['name' => 'ui', 'quantity' => 1, 'unit' => 'stuks'],
        ]];
        $first = $this->actingAs($this->owner)->postJson("/api/lists/{$list}/ingredients", $payload)->assertOk();
        $first->assertJsonPath('data.added', ['Kipdijen (500 g)', 'Ui (2 stuks)'])
            ->assertJsonPath('data.skipped.0.name', 'Ui (1 stuks)')
            ->assertJsonPath('data.stores', ['Kipdijen (500 g)' => 'Saleh', 'Ui (2 stuks)' => 'Nettorama']);

        // Second tap: everything is open already.
        $this->actingAs($this->owner)->postJson("/api/lists/{$list}/ingredients", $payload)->assertOk()->assertJsonPath('data.added', [])->assertJsonCount(3, 'data.skipped');

        // A ticked one is put back with the new amount and keeps its shop.
        $ui = ListItem::query()->where('list_id', $list)->where('name', 'Ui (2 stuks)')->firstOrFail();
        $this->sync($this->owner, [['type' => 'update_item', 'item_id' => $ui->id, 'status' => 'done']])->assertOk();
        $this->actingAs($this->owner)->postJson("/api/lists/{$list}/ingredients", ['items' => [['name' => 'Ui', 'quantity' => 3, 'unit' => 'stuks']]])->assertOk()
            ->assertJsonPath('data.reopened', ['Ui (3 stuks)']);
        $this->assertSame(['open', 'Ui (3 stuks)', 'Nettorama'], [$ui->refresh()->status, $ui->name, $ui->store_name]);
    }

    public function test_a_known_product_gives_its_name_and_shop_and_learns_the_recipe_name(): void
    {
        $list = $this->createList($this->owner);
        $this->actingAs($this->owner)->postJson("/api/lists/{$list}/stores", ['name' => 'Albert Heijn'])->assertCreated();
        $this->sync($this->owner, [['type' => 'add_item', 'item_id' => (string) Str::uuid(), 'list_id' => $list, 'name' => 'Champignons', 'store' => 'Albert Heijn']])->assertOk();
        $productId = Cast::string(DB::table('list_products')->where('list_id', $list)->value('id'));

        // The matcher knows "Kastanjechampignons" is a kind of champignons; the shop follows.
        $this->actingAs($this->owner)->postJson("/api/lists/{$list}/ingredients", ['items' => [['name' => 'Kastanjechampignons', 'quantity' => 150, 'unit' => 'g']]])->assertOk()
            ->assertJsonPath('data.stores', ['Kastanjechampignons (150 g)' => 'Albert Heijn'])->assertJsonPath('data.matches.Kastanjechampignons (150 g).product_id', $productId);

        // An explicit product id takes the fixed name, puts the ticked line back and remembers the recipe name as an alias; an unknown id changes nothing.
        $this->sync($this->owner, [['type' => 'update_item', 'item_id' => Cast::string(ListItem::query()->where('list_id', $list)->where('name', 'Champignons')->value('id')), 'status' => 'done']])->assertOk();
        $this->actingAs($this->owner)->postJson("/api/lists/{$list}/ingredients", ['items' => [['name' => 'Bruine champignon', 'quantity' => 1, 'unit' => 'doos', 'product_id' => $productId]]])->assertOk()
            ->assertJsonPath('data.reopened', ['Champignons (1 doos)']);
        $this->assertTrue(DB::table('list_product_aliases')->where('product_id', $productId)->where('alias_key', 'bruine champignon')->exists());
        $before = ListItem::query()->count();
        $this->actingAs($this->owner)->postJson("/api/lists/{$list}/ingredients", ['items' => [['name' => 'Zout'], ['name' => 'Peper', 'product_id' => (string) Str::uuid()]]])->assertUnprocessable();
        $this->assertSame($before, ListItem::query()->count());
    }

    public function test_the_import_merges_shops_and_keeps_notes_and_dates(): void
    {
        $export = [
            'meta' => ['soort' => 'lijstjes-export'],
            'ha' => [
                'lists' => [['entity_id' => 'todo.klussen', 'name' => 'Klussen'], ['entity_id' => 'todo.boodschappen', 'name' => 'Boodschappen']],
                'items' => [
                    'todo.boodschappen' => [
                        ['uid' => 'u1', 'summary' => 'Gehakt (500 g)', 'status' => 'needs_action', 'description' => "🏪 slager\nvers graag"],
                        ['uid' => 'u2', 'summary' => 'Melk', 'status' => 'completed', 'description' => '🏪 Slager', 'completed' => '2026-12-20T10:00:00+00:00'],
                        ['uid' => 'u3', 'summary' => 'Kaarsen', 'status' => 'needs_action', 'due' => '2026-12-24T18:00:00'],
                    ],
                    'todo.klussen' => [],
                ],
            ],
            'data' => [
                'stores' => [['entity_id' => 'todo.boodschappen', 'name' => 'slager'], ['entity_id' => 'todo.boodschappen', 'name' => 'Slager']],
                'templates' => [['entity_id' => 'todo.boodschappen', 'name' => 'Pasta-avond', 'items' => ['Spaghetti', 'Gehakt']]],
                'listSettings' => ['todo.klussen' => ['templatesEnabled' => false, 'storesEnabled' => false]],
                'listOrder' => ['todo.boodschappen', 'todo.klussen'],
                'itemStoreMemory' => [['entity_id' => 'todo.boodschappen', 'itemKey' => 'gehakt', 'store' => 'slager']],
                'itemHistory' => [['entity_id' => 'todo.boodschappen', 'itemKey' => 'melk', 'summary' => 'Melk', 'count' => 12, 'lastUsed' => 1766300000000]],
            ],
        ];
        $report = app(ListImporter::class)->import($export, $this->owner);
        $this->assertCount(2, $report);

        $list = TodoList::query()->where('ha_entity_id', 'todo.boodschappen')->firstOrFail();
        $this->assertSame([0, true, true], [$list->position, $list->stores_enabled, $list->templates_enabled], 'order from listOrder, switches auto-detected');
        $this->assertSame(['Slager'], DB::table('list_stores')->where('list_id', $list->id)->pluck('name')->all());
        $items = ListItem::query()->where('list_id', $list->id)->orderBy('position')->get();
        $this->assertSame(['Slager', 'vers graag', 'open'], [$items[0]->store_name, $items[0]->note, $items[0]->status]);
        $this->assertSame(['Slager', 'done'], [$items[1]->store_name, $items[1]->status]);
        $this->assertSame('2026-12-24', $items[2]->due_date?->format('Y-m-d'), 'only the date is kept');
        $this->assertSame('Slager', DB::table('list_products')->where('list_id', $list->id)->value('store_name'));
        $this->assertSame(12, Cast::int(DB::table('list_item_history')->where('list_id', $list->id)->value('use_count')));
        $this->assertFalse(TodoList::query()->where('ha_entity_id', 'todo.klussen')->firstOrFail()->stores_enabled);

        // Again: nothing replaced without the flag; with it the list is rebuilt, not doubled.
        $this->assertStringContainsString('bestaat al', app(ListImporter::class)->import($export, $this->owner)[0]);
        app(ListImporter::class)->import($export, $this->owner, true);
        $this->assertSame(2, TodoList::query()->count());
        $this->assertSame(3, ListItem::query()->count());
    }

    public function test_the_owner_imports_an_export_from_the_app_and_a_member_cannot(): void
    {
        $export = ['meta' => ['soort' => 'lijstjes-export'], 'ha' => ['lists' => [['entity_id' => 'todo.boodschappen', 'name' => 'Boodschappen']], 'items' => ['todo.boodschappen' => [['uid' => 'u1', 'summary' => 'Melk', 'status' => 'needs_action']]]], 'data' => []];

        $member = User::factory()->member()->withTwoFactor()->create();
        $this->actingAs($member)->postJson('/api/lists/import', ['export' => $export])->assertForbidden();
        $this->actingAs($this->owner)->postJson('/api/lists/import', ['export' => ['meta' => ['soort' => 'iets-anders'], 'ha' => ['lists' => []]]])->assertUnprocessable();

        $this->actingAs($this->owner)->postJson('/api/lists/import', ['export' => $export])->assertOk()->assertJsonCount(1, 'data.report');
        $this->assertSame(1, ListItem::query()->count());
        $this->actingAs($this->owner)->postJson('/api/lists/import', ['export' => $export])->assertOk();
        $this->assertSame(1, ListItem::query()->count(), 'a second run does not double anything');
    }

    public function test_the_module_follows_the_pwa_part_switch(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        $this->actingAs($member)->withHeader('X-Pwa-Part', 'lists')->getJson('/api/lists/content')->assertOk();
        DB::table('app_settings')->insert(['id' => (string) Str::uuid7(), 'key' => 'pwa', 'value' => json_encode(['enabled' => true, 'parts' => ['lists' => ['enabled' => false, 'roles' => ['owner', 'member']]]]), 'updated_by' => $this->owner->id, 'updated_at' => now()]);
        $this->app->make(PwaSettings::class)->forget();
        $this->actingAs($member)->withHeader('X-Pwa-Part', 'lists')->getJson('/api/lists/content')->assertForbidden()->assertJsonPath('code', 'pwa_part_off');
    }

    public function test_ticked_items_go_after_a_day(): void
    {
        $list = $this->createList($this->owner);
        [$old, $fresh, $open] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
        $this->sync($this->owner, array_map(static fn (string $id): array => ['type' => 'add_item', 'item_id' => $id, 'list_id' => $list, 'name' => 'x'.$id], [$old, $fresh, $open]))->assertOk();
        $this->sync($this->owner, [['type' => 'update_item', 'item_id' => $old, 'status' => 'done'], ['type' => 'update_item', 'item_id' => $fresh, 'status' => 'done']])->assertOk();
        ListItem::query()->whereKey($old)->update(['completed_at' => now()->subHours(25)]);
        DB::table('list_mutations')->update(['created_at' => now()->subDays(31)]);

        $command = $this->artisan('lists:prune');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertSuccessful()->run();
        $this->assertEqualsCanonicalizing([$fresh, $open], ListItem::query()->where('list_id', $list)->pluck('id')->all());
        $this->assertSame(0, DB::table('list_mutations')->count());
    }
}
