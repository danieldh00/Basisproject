<?php

namespace Tests\Unit\Domains\Wine;

use App\Domains\Wine\TasteQuiz;
use PHPUnit\Framework\TestCase;

final class TasteQuizTest extends TestCase
{
    public function test_a_trait_is_the_average_of_the_answers_that_touch_it(): void
    {
        $result = TasteQuiz::result(['coffee' => 'black', 'chocolate' => 'sometimes']);

        $this->assertNotNull($result);
        $traits = array_column($result['traits'], 'value', 'trait');
        $this->assertSame(3.5, $traits['tannin']);
        $this->assertSame(3.0, $traits['body']);
    }

    public function test_kinds_come_from_the_multiple_question_and_nothing_gives_null(): void
    {
        $result = TasteQuiz::result(['kinds' => ['white', 'sparkling']]);

        $this->assertNotNull($result);
        $this->assertSame([], $result['traits']);
        $this->assertSame(['white', 'sparkling'], $result['kinds']);
        $this->assertNull(TasteQuiz::result([]));
        $this->assertNull(TasteQuiz::result(['coffee' => 'unknown']));
    }

    public function test_every_question_has_unique_option_ids(): void
    {
        foreach (TasteQuiz::questions() as $question) {
            $ids = array_column($question['options'], 'id');
            $this->assertSame($ids, array_values(array_unique($ids)), $question['id']);
        }
    }
}
