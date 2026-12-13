<?php

namespace App\Domains\Mcp\Tools\Reports;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * The fill-in rules for a report over MCP (ADR 0040): which questions the Claude of the reporter asks before
 * create-request, so a builder can build without asking back. The answers arrive as separate arguments and are written
 * into the description as sections with a heading; the report itself keeps one text field, so the dashboard, get-request
 * and the task card show everything without a migration. A required question the reporter cannot answer gets
 * "don't know" or "doesn't matter": then the builder chooses.
 */
final class ReportTemplate
{
    /** Length of one answer; the sections together still have to fit the 10,000 characters of the description. */
    public const int MAX_ANSWER = 3000;

    /** The composed description; the column holds more, the limit keeps a report readable. */
    public const int MAX_BODY = 10000;

    /**
     * Every question: argument => [heading, for which type (all, bug or wish), required, explanation for the schema].
     * The order is the order of the sections in the description.
     *
     * @var array<string, array{0: string, 1: 'all'|'bug'|'wish', 2: bool, 3: string}>
     */
    public const array QUESTIONS = [
        'where' => ['Where', 'all', true, 'Menu path as in the app (for example Articles > All articles > + Article)'],
        'url' => ['Address (URL)', 'all', false, 'The address from the address bar'],
        'role' => ['User role', 'all', true, 'Admin, employee or customer'],
        'current' => ['Current situation', 'all', true, 'What the reporter sees and does now, step by step'],
        'desired' => ['Desired situation', 'all', true, 'What the reporter wants to see and do, step by step'],
        'acceptance' => ['Done when', 'all', true, '1 to 3 checkable sentences starting with "Done when ..."'],
        'out_of_scope' => ['Out of scope', 'all', true, 'What does NOT belong in it'],
        'priority_reason' => ['Why this priority', 'all', true, 'Blocks work, annoying, or nice to have, and why'],
        'related' => ['Related to', 'all', false, 'Other requests (TAK numbers) that are related'],
        'steps' => ['Steps to reproduce', 'bug', true, 'Numbered steps to reproduce the bug'],
        'error' => ['What happened', 'bug', true, 'What happened versus what the reporter expected; copy an error message verbatim'],
        'when' => ['When and how often', 'bug', true, 'Date and time, and whether it always or sometimes happens'],
        'subject' => ['Which article, customer or order', 'bug', false, 'Name or number, if it only happens there'],
        'users' => ['Who uses it and how often', 'wish', true, 'Who uses it and how often'],
        'must_have' => ['Must have', 'wish', true, 'What must be in it, in order of importance'],
        'nice_to_have' => ['Nice to have', 'wish', false, 'What would be nice, in order of importance'],
        'fallback' => ['If it cannot be exactly like this', 'wish', true, 'Prefer A, prefer B, or ask first'],
        'examples' => ['Examples', 'wish', false, 'Desired text, numbers or layout, if fixed'],
        'design' => ['Appearance', 'wish', true, 'Does the look change? See screen options first, or leave it to the builder'],
        'description' => ['Notes', 'all', false, 'Anything else the builder needs to know'],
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
                $for === 'all' && $required => 'Required',
                $for === 'all' => 'Optional',
                $required => 'Required for a '.$for,
                default => 'Optional for a '.$for,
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
