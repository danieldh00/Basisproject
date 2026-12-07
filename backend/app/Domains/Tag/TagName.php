<?php

namespace App\Domains\Tag;

/**
 * How a tag name is written (ADR 0024): lower case, no spaces (a space becomes a hyphen), at most 30
 * characters, starting with a letter or digit. "#Home Assistant" and "home-assistant" are the same tag.
 */
final class TagName
{
    public const int MAX_LENGTH = 30;

    /** At most this many tags on one project or idea. */
    public const int MAX_PER_ITEM = 10;

    /** After normalize(): a letter or digit, then letters, digits and hyphens. */
    public const string PATTERN = '/^[\p{L}\p{N}][\p{L}\p{N}-]{0,29}$/u';

    /**
     * Composes characters (NFC, so a decomposed "é" is one letter), trims, drops leading #, lower-cases and
     * turns runs of whitespace into one hyphen.
     */
    public static function normalize(string $name): string
    {
        $composed = \Normalizer::normalize($name, \Normalizer::FORM_C);
        $name = ltrim(self::trimUnicode(is_string($composed) ? $composed : $name), '#');

        return mb_strtolower((string) preg_replace('/\s+/u', '-', self::trimUnicode($name)));
    }

    /** Like trim(), but also for Unicode whitespace such as a no-break space (as JavaScript's trim() does). */
    private static function trimUnicode(string $text): string
    {
        return (string) preg_replace('/^\s+|\s+$/u', '', $text);
    }

    /**
     * Normalizes a list from a request and drops names that are the same after normalizing ("Werk" and
     * "#werk"); anything that is not a list, or not a string in it, is left for validation to report.
     */
    public static function normalizeList(mixed $names): mixed
    {
        if (! is_array($names) || ! array_is_list($names)) {
            return $names;
        }

        $seen = [];
        $result = [];
        foreach ($names as $name) {
            if (is_string($name)) {
                $name = self::normalize($name);
                if (isset($seen[$name])) {
                    continue;
                }
                $seen[$name] = true;
            }
            $result[] = $name;
        }

        return $result;
    }

    /**
     * The validated `tags` value as a list of names, or null when the request did not send it.
     *
     * @return list<string>|null
     */
    public static function fromValidated(mixed $tags): ?array
    {
        return is_array($tags) ? array_values(array_map(fn (mixed $name): string => is_string($name) ? $name : '', $tags)) : null;
    }

    /**
     * Validation for one tag name, after normalize().
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['string', 'max:'.self::MAX_LENGTH, 'regex:'.self::PATTERN];
    }

    /**
     * Validation for the `tags` field of a project or idea: the full new set of tag names.
     *
     * @return array<string, list<string>>
     */
    public static function listRules(): array
    {
        return [
            'tags' => ['sometimes', 'array', 'list', 'max:'.self::MAX_PER_ITEM],
            'tags.*' => ['required', ...self::rules()],
        ];
    }
}
