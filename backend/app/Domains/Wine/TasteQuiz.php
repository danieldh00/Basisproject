<?php

namespace App\Domains\Wine;

/**
 * The short taste quiz (ADR 0068). The owner does not know wine words, so every question is about food and drink he knows;
 * each answer points at a trait of the taste profile (1 to 5, the same scale as the wines) or at a kind of wine. A trait is
 * the average of the answers that touch it. The result is a starting profile; verdicts on real wines weigh more once there
 * are enough of them.
 */
final class TasteQuiz
{
    public const string KINDS_QUESTION = 'kinds';

    /**
     * @return list<array{id: string, text: string, multiple: bool, options: list<array{id: string, label: string, traits: array<string, int>, kinds?: list<string>}>}>
     */
    public static function questions(): array
    {
        return [
            ['id' => 'coffee', 'text' => 'Hoe drink je je koffie?', 'multiple' => false, 'options' => [
                ['id' => 'black', 'label' => 'Zwart', 'traits' => ['tannin' => 4]],
                ['id' => 'milk', 'label' => 'Met melk', 'traits' => ['tannin' => 3]],
                ['id' => 'sweet', 'label' => 'Met suiker, of ik drink geen koffie', 'traits' => ['tannin' => 2]],
            ]],
            ['id' => 'citrus', 'text' => 'Een stukje grapefruit of citroen eten?', 'multiple' => false, 'options' => [
                ['id' => 'fresh', 'label' => 'Lekker fris', 'traits' => ['acidity' => 5]],
                ['id' => 'ok', 'label' => 'Gaat wel', 'traits' => ['acidity' => 3]],
                ['id' => 'sour', 'label' => 'Te zuur voor mij', 'traits' => ['acidity' => 1]],
            ]],
            ['id' => 'sweet-drink', 'text' => 'Hoe zoet drink je het liefst (cola, limonade, thee)?', 'multiple' => false, 'options' => [
                ['id' => 'sweet', 'label' => 'Lekker zoet', 'traits' => ['sweetness' => 4]],
                ['id' => 'little', 'label' => 'Een beetje zoet', 'traits' => ['sweetness' => 3]],
                ['id' => 'dry', 'label' => 'Liever niet zoet', 'traits' => ['sweetness' => 1]],
            ]],
            ['id' => 'chocolate', 'text' => 'Pure chocolade?', 'multiple' => false, 'options' => [
                ['id' => 'dark', 'label' => 'Hoe donkerder hoe beter', 'traits' => ['tannin' => 4, 'body' => 4]],
                ['id' => 'sometimes', 'label' => 'Af en toe', 'traits' => ['tannin' => 3, 'body' => 3]],
                ['id' => 'milk', 'label' => 'Liever melkchocolade', 'traits' => ['tannin' => 2, 'body' => 2]],
            ]],
            ['id' => 'soup', 'text' => 'Soep of saus?', 'multiple' => false, 'options' => [
                ['id' => 'light', 'label' => 'Licht en helder', 'traits' => ['body' => 2]],
                ['id' => 'either', 'label' => 'Maakt me niet uit', 'traits' => ['body' => 3]],
                ['id' => 'rich', 'label' => 'Romig en stevig', 'traits' => ['body' => 4]],
            ]],
            ['id' => 'roasted', 'text' => 'Geroosterd, gerookt of van de barbecue?', 'multiple' => false, 'options' => [
                ['id' => 'love', 'label' => 'Heerlijk', 'traits' => ['oak' => 4]],
                ['id' => 'ok', 'label' => 'Gaat wel', 'traits' => ['oak' => 3]],
                ['id' => 'no', 'label' => 'Liever niet', 'traits' => ['oak' => 1]],
            ]],
            ['id' => 'fruit', 'text' => 'Rijp zoet fruit zoals kers, banaan of mango?', 'multiple' => false, 'options' => [
                ['id' => 'love', 'label' => 'Dol op', 'traits' => ['fruit' => 5]],
                ['id' => 'ok', 'label' => 'Gaat wel', 'traits' => ['fruit' => 3]],
                ['id' => 'less', 'label' => 'Liever niet zo fruitig', 'traits' => ['fruit' => 2]],
            ]],
            ['id' => self::KINDS_QUESTION, 'text' => 'Welke soorten wijn heb je weleens lekker gevonden? (meer dan één mag)', 'multiple' => true, 'options' => [
                ['id' => 'red', 'label' => 'Rood', 'traits' => [], 'kinds' => ['red']],
                ['id' => 'white', 'label' => 'Wit', 'traits' => [], 'kinds' => ['white']],
                ['id' => 'rose', 'label' => 'Rosé', 'traits' => [], 'kinds' => ['rose']],
                ['id' => 'sparkling', 'label' => 'Bubbels', 'traits' => [], 'kinds' => ['sparkling']],
            ]],
        ];
    }

    /**
     * The rules for saving answers: only known questions and options, at least one answer.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        // Only known question ids as keys (a stray key would be dropped by the validator and leave nothing to save).
        $rules = ['answers' => ['required', 'array:'.implode(',', array_column(self::questions(), 'id')), 'min:1']];
        foreach (self::questions() as $question) {
            $ids = array_column($question['options'], 'id');
            $key = 'answers.'.$question['id'];
            if ($question['multiple']) {
                $rules[$key] = ['sometimes', 'array', 'min:1', 'max:'.count($ids)];
                $rules[$key.'.*'] = ['string', 'distinct', 'in:'.implode(',', $ids)];
            } else {
                $rules[$key] = ['sometimes', 'string', 'in:'.implode(',', $ids)];
            }
        }

        return $rules;
    }

    /**
     * The starting profile from the answers, or null when no answer points at anything.
     *
     * @param  array<string, mixed>  $answers  question id => option id (or list of option ids)
     * @return array{traits: list<array{trait: string, value: float}>, kinds: list<string>}|null
     */
    public static function result(array $answers): ?array
    {
        /** @var array<string, list<int>> $values */
        $values = [];
        $kinds = [];
        foreach (self::questions() as $question) {
            $given = $answers[$question['id']] ?? null;
            $chosen = is_array($given) ? $given : [$given];
            foreach ($question['options'] as $option) {
                if (! in_array($option['id'], $chosen, true)) {
                    continue;
                }
                foreach ($option['traits'] as $trait => $value) {
                    $values[$trait][] = $value;
                }
                array_push($kinds, ...($option['kinds'] ?? []));
            }
        }
        $traits = [];
        foreach (WineProfile::TRAITS as $trait) {
            if (isset($values[$trait])) {
                $traits[] = ['trait' => $trait, 'value' => round(array_sum($values[$trait]) / count($values[$trait]), 1)];
            }
        }

        return $traits === [] && $kinds === [] ? null : ['traits' => $traits, 'kinds' => array_values(array_unique($kinds))];
    }
}
