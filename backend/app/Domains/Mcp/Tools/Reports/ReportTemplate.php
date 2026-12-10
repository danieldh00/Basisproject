<?php

namespace App\Domains\Mcp\Tools\Reports;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * The fill-in rules for a report over MCP (ADR 0040): which questions the Claude of the reporter asks before
 * create-request, so a builder can build without asking back. The answers arrive as separate arguments and are written
 * into the description as sections with a heading; the report itself keeps one text field, so the dashboard, get-request
 * and the task card show everything without a migration. A required question the reporter cannot answer gets
 * "weet ik niet" or "maakt niet uit": then the builder chooses.
 */
final class ReportTemplate
{
    /** Length of one answer; the sections together still have to fit the 10,000 characters of the description. */
    public const int MAX_ANSWER = 3000;

    /** The composed description; the column holds more, the limit keeps a report readable. */
    public const int MAX_BODY = 10000;

    /**
     * Every question: argument => [heading, for which type (all, bug or wens), required, explanation for the schema].
     * The order is the order of the sections in the description.
     *
     * @var array<string, array{0: string, 1: 'all'|'bug'|'wens', 2: bool, 3: string}>
     */
    public const array QUESTIONS = [
        'where' => ['Waar', 'all', true, 'Menupad zoals in de app (bijvoorbeeld Artikelen > Alle artikelen > + Artikel)'],
        'url' => ['Adres (URL)', 'all', false, 'Het adres uit de adresbalk'],
        'role' => ['Rol van de gebruiker', 'all', true, 'Beheerder, medewerker of klant'],
        'current' => ['Huidige situatie', 'all', true, 'Wat de melder nu ziet en doet, stap voor stap'],
        'desired' => ['Gewenste situatie', 'all', true, 'Wat de melder wil zien en doen, stap voor stap'],
        'acceptance' => ['Klaar als', 'all', true, '1 tot 3 controleerbare zinnen die beginnen met "Klaar als ..."'],
        'out_of_scope' => ['Hoort er niet bij', 'all', true, 'Wat er NIET bij hoort'],
        'priority_reason' => ['Waarom deze prioriteit', 'all', true, 'Blokkeert werk, hinderlijk, of mooi meegenomen, en waarom'],
        'related' => ['Hangt samen met', 'all', false, 'Andere meldingen (TAK-nummers) die ermee samenhangen'],
        'steps' => ['Stappen om het na te doen', 'bug', true, 'Genummerde stappen om de bug na te doen'],
        'error' => ['Wat er gebeurde', 'bug', true, 'Wat er gebeurde tegenover wat de melder verwachtte; een foutmelding letterlijk overnemen'],
        'when' => ['Wanneer en hoe vaak', 'bug', true, 'Datum en tijd, en of het altijd of soms gebeurt'],
        'subject' => ['Bij welk artikel, klant of order', 'bug', false, 'Naam of nummer, als het alleen daar gebeurt'],
        'users' => ['Wie gebruikt het en hoe vaak', 'wens', true, 'Wie het gebruikt en hoe vaak'],
        'must_have' => ['Moet hebben', 'wens', true, 'Wat er zeker in moet, in volgorde van belang'],
        'nice_to_have' => ['Mag ook', 'wens', false, 'Wat mooi meegenomen is, in volgorde van belang'],
        'fallback' => ['Als het niet precies zo kan', 'wens', true, 'Liever A, liever B, of eerst vragen'],
        'examples' => ['Voorbeelden', 'wens', false, 'Gewenste tekst, getallen of indeling, als die vastliggen'],
        'design' => ['Uiterlijk', 'wens', true, 'Verandert het uiterlijk? Eerst schermopties zien, of de bouwer vrij laten'],
        'description' => ['Toelichting', 'all', false, 'Al het andere dat de bouwer moet weten'],
    ];

    /**
     * Validation rules for every question (each optional here; missing() says which required ones are empty).
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        $rules = [];
        foreach (array_keys(self::QUESTIONS) as $key) {
            $rules[$key] = ['nullable', 'string', 'max:'.self::MAX_ANSWER];
        }

        return $rules;
    }

    /**
     * The headings of the required questions of this type that have no answer, in the order of the template.
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public static function missing(array $input, string $type): array
    {
        $missing = [];
        foreach (self::QUESTIONS as $key => [$heading, $for, $required]) {
            if ($required && self::applies($for, $type) && self::answer($input, $key) === null) {
                $missing[] = $heading;
            }
        }

        return $missing;
    }

    /**
     * The description: one section per answered question, "## Heading" and the answer.
     *
     * @param  array<string, mixed>  $input
     */
    public static function body(array $input, string $type): string
    {
        $sections = [];
        foreach (self::QUESTIONS as $key => [$heading, $for]) {
            $answer = self::answer($input, $key);
            if ($answer !== null && self::applies($for, $type)) {
                $sections[] = '## '.$heading."\n".$answer;
            }
        }

        return implode("\n\n", $sections);
    }

    /**
     * The schema entries of the questions, explained per type.
     *
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        $entries = [];
        foreach (self::QUESTIONS as $key => [, $for, $required, $explanation]) {
            $when = match (true) {
                $for === 'all' && $required => 'Verplicht',
                $for === 'all' => 'Optioneel',
                $required => 'Verplicht bij een '.$for,
                default => 'Optioneel bij een '.$for,
            };
            $entries[$key] = $schema->string()->max(self::MAX_ANSWER)->description($when.'. '.$explanation.'.');
        }

        return $entries;
    }

    private static function applies(string $for, string $type): bool
    {
        return $for === 'all' || $for === $type;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function answer(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
