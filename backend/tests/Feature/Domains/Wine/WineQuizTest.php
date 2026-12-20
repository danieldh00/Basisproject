<?php

namespace Tests\Feature\Domains\Wine;

use App\Domains\Mcp\DashboardServer;
use App\Domains\Mcp\Tools\Wines\GetTasteProfileTool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The taste quiz (ADR 0068): the questions, saving answers and the starting profile on "Mijn smaak" and over MCP.
 */
final class WineQuizTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create();
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
    }

    public function test_the_owner_reads_the_questions_saves_answers_and_gets_a_result(): void
    {
        $this->actingAs($this->owner)->getJson('/api/wines/quiz')->assertOk()
            ->assertJsonCount(8, 'data.questions')->assertJsonPath('data.answers', null)->assertJsonPath('data.result', null);

        $this->putJson('/api/wines/quiz', ['answers' => ['coffee' => 'black', 'kinds' => ['red', 'white']]])->assertOk()
            ->assertJsonPath('data.answers.coffee', 'black')->assertJsonPath('data.result.traits.0.trait', 'tannin')
            ->assertJsonPath('data.result.kinds', ['red', 'white']);
        // A second save replaces the first.
        $this->putJson('/api/wines/quiz', ['answers' => ['citrus' => 'sour']])->assertOk()->assertJsonPath('data.result.traits.0.trait', 'acidity');
        $this->assertDatabaseCount('wine_quiz', 1);
        $this->getJson('/api/wines/quiz')->assertOk()->assertJsonPath('data.answers.citrus', 'sour')->assertJsonMissingPath('data.answers.coffee');
    }

    public function test_unknown_questions_and_options_are_refused(): void
    {
        $this->actingAs($this->owner)->putJson('/api/wines/quiz', ['answers' => []])->assertUnprocessable();
        $this->putJson('/api/wines/quiz', ['answers' => ['coffee' => 'tea']])->assertUnprocessable();
        $this->putJson('/api/wines/quiz', ['answers' => ['kinds' => ['red', 'red']]])->assertUnprocessable();
        $this->putJson('/api/wines/quiz', ['answers' => ['kinds' => ['purple']]])->assertUnprocessable();
        $this->putJson('/api/wines/quiz', ['answers' => ['foo' => 'x']])->assertUnprocessable();
        $this->putJson('/api/wines/quiz', ['answers' => ['kinds' => []]])->assertUnprocessable();
    }

    public function test_members_cannot_use_it(): void
    {
        $member = User::factory()->member()->withTwoFactor()->create();
        $this->actingAs($member)->getJson('/api/wines/quiz')->assertForbidden();
        $this->putJson('/api/wines/quiz', ['answers' => ['coffee' => 'black']])->assertForbidden();
    }

    public function test_the_taste_profile_and_the_mcp_tool_carry_the_quiz(): void
    {
        $this->actingAs($this->owner)->getJson('/api/wines/taste')->assertOk()->assertJsonPath('data.quiz', null);
        $this->putJson('/api/wines/quiz', ['answers' => ['soup' => 'rich']])->assertOk();

        $this->getJson('/api/wines/taste')->assertOk()->assertJsonPath('data.quiz.traits.0', ['trait' => 'body', 'value' => 4]);
        DashboardServer::actingAs($this->owner)->tool(GetTasteProfileTool::class, [])->assertOk()->assertSee(['quiz', 'body']);
    }
}
