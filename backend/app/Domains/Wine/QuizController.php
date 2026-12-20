<?php

namespace App\Domains\Wine;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The taste quiz (ADR 0068): the questions, the saved answers and the starting profile they give. */
final class QuizController
{
    public function show(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => self::payload(WineQuiz::forUser($request->user()?->getAuthIdentifier()))]);
    }

    public function save(SaveQuizRequest $request): JsonResponse
    {
        /** @var array<string, string|list<string>> $answers */
        $answers = $request->validated('answers');
        $userId = $request->user()?->getAuthIdentifier();
        abort_unless(is_string($userId), 401);
        $quiz = WineQuiz::query()->updateOrCreate(['user_id' => $userId], ['answers' => $answers]);

        return new JsonResponse(['data' => self::payload($quiz)]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(?WineQuiz $quiz): array
    {
        return [
            'questions' => array_map(static fn (array $question): array => [
                'id' => $question['id'],
                'text' => $question['text'],
                'multiple' => $question['multiple'],
                'options' => array_map(static fn (array $option): array => ['id' => $option['id'], 'label' => $option['label']], $question['options']),
            ], TasteQuiz::questions()),
            'answers' => $quiz?->answers,
            'result' => $quiz === null ? null : TasteQuiz::result($quiz->answers),
            'taken_at' => $quiz?->updated_at->toIso8601ZuluString(),
        ];
    }
}
