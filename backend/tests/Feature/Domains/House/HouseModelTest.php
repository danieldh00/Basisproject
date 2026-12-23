<?php

namespace Tests\Feature\Domains\House;

use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The private house file (ADR 0078): owner only, encrypted, replaced as a whole, nothing but numbers and short texts. */
final class HouseModelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    public function test_only_the_owner_with_2fa_reads_or_changes_the_house(): void
    {
        $this->getJson('/api/house/model')->assertUnauthorized();
        $this->putJson('/api/house/model', ['model' => self::model()])->assertUnauthorized();
        $this->deleteJson('/api/house/model')->assertUnauthorized();

        $this->actingAs(User::factory()->withTwoFactor()->create(['role' => UserRole::Member]));
        $this->getJson('/api/house/model')->assertForbidden();
        $this->putJson('/api/house/model', ['model' => self::model()])->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/house/model')->assertForbidden();
    }

    public function test_changing_needs_a_password_confirmation(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $this->putJson('/api/house/model', ['model' => self::model()])->assertStatus(423);
        $this->deleteJson('/api/house/model')->assertStatus(423);
    }

    public function test_a_house_is_stored_encrypted_replaced_and_removed(): void
    {
        $this->confirmedOwner();
        $this->getJson('/api/house/model')->assertOk()->assertExactJson(['data' => null]);

        $this->putJson('/api/house/model', ['model' => self::model()])->assertOk();
        $this->putJson('/api/house/model', ['model' => self::model(['name' => 'Tweede huis'])])->assertOk();
        $answer = $this->getJson('/api/house/model')->assertOk()->assertJsonPath('data.model.name', 'Tweede huis')->assertJsonPath('data.model.levels.0.floor', 0.05);
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));

        $this->assertDatabaseCount('house_models', 1);
        $stored = DB::table('house_models')->value('content');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('Tweede huis', $stored);
        $this->assertDatabaseHas('audit_log', ['event' => 'house.model_saved']);

        $this->deleteJson('/api/house/model')->assertOk()->assertExactJson(['data' => null]);
        $this->assertDatabaseCount('house_models', 0);
    }

    public function test_the_complete_example_house_of_the_page_is_accepted(): void
    {
        // The page's own example uses every part of the format, so a part that only one side knows fails here.
        $house = json_decode((string) file_get_contents(base_path('../frontend/src/huis/demo/house.json')), true);
        $this->assertIsArray($house);
        $this->assertArrayHasKey('places', $house);
        $this->assertArrayHasKey('unmeasured', $house);
        $this->assertArrayHasKey('routes', $house);
        $this->assertArrayHasKey('curtains', $house);

        $this->confirmedOwner();
        $this->putJson('/api/house/model', ['model' => $house])->assertOk();
        $this->getJson('/api/house/model')->assertOk()->assertJson(['data' => ['model' => $house]]);
    }

    public function test_a_level_holds_as_much_furniture_as_the_page_accepts(): void
    {
        $chair = ['shape' => 'box', 'at' => [1, 2, 0], 'size' => [0.4, 0.4, 0.8]];
        $level = ['id' => 'begane-grond', 'name' => 'Begane grond', 'floor' => 0.05];

        $this->confirmedOwner();
        $this->putJson('/api/house/model', ['model' => self::model(['levels' => [[...$level, 'items' => array_fill(0, 600, $chair)]]])])->assertOk();
        $this->putJson('/api/house/model', ['model' => self::model(['levels' => [[...$level, 'items' => array_fill(0, 601, $chair)]]])])->assertStatus(422);
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('badModels')]
    public function test_anything_else_is_refused(array $change): void
    {
        $this->confirmedOwner();
        $this->putJson('/api/house/model', ['model' => self::model($change)])->assertUnprocessable();
        $this->assertDatabaseCount('house_models', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function badModels(): array
    {
        $deep = [];
        for ($i = 0; $i < 12; $i++) {
            $deep = [$deep];
        }

        return [
            'other version' => [['version' => 2]],
            'unknown part' => [['script' => 'x']],
            'no levels' => [['levels' => []]],
            'level is not an object' => [['levels' => ['begane grond']]],
            'long text' => [['estimates' => [str_repeat('a', 201)]]],
            'number out of range' => [['outside' => ['ground' => ['x' => [0, 5000]]]]],
            'strange key' => [['outside' => ['<b>' => 1]]],
            'too deep' => [['outside' => ['ground' => $deep]]],
            'too many' => [['flatRoofs' => array_fill(0, 601, 1)]],
        ];
    }

    private function confirmedOwner(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create());
        $this->withSession(['auth.password_confirmed_at' => time()]);
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array<string, mixed>
     */
    private static function model(array $change = []): array
    {
        return [...['version' => 1, 'name' => 'Voorbeeldhuis', 'levels' => [['id' => 'begane-grond', 'floor' => 0.05]], 'outside' => ['ground' => ['x' => [-5, 5], 'y' => [-5, 5]]]], ...$change];
    }
}
