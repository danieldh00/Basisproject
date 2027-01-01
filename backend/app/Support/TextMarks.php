<?php

namespace App\Support;

/**
 * The markdown marks Claude writes in comments (**bold**, *italic*, `code`, ## heading), for the places outside the app:
 * shown in a mail, left out of a push message, which has no markup. The app itself uses frontend/src/markdown.ts
 * (ADR 0042); the patterns are the same. Lists and links stay as typed, they read fine as text.
 */
final class TextMarks
{
    private const string INLINE = '/`([^`\n]+)`|\*\*(.+?)\*\*|(?<![*\w])\*([^*\s][^*\n]*?)\*(?!\w)/u';

    private const string HEADING = '/^#{1,6}[ \t]+(.+?)[ \t]*#*$/mu';

    /** Escaped HTML for a mail: the text is escaped first, so the only tags are the ones added here. */
    public static function html(string $text): string
    {
        // No marks inside a heading: it is bold as a whole.
        $html = self::replace(self::HEADING, self::lines(e($text)), static fn (array $match): string => '<strong>'.self::inline($match[1], false).'</strong>');

        return nl2br(self::inline($html, true));
    }

    /** The same text without the marks. */
    public static function plain(string $text): string
    {
        return self::inline(self::replace(self::HEADING, self::lines($text), static fn (array $match): string => $match[1]), false);
    }

    private static function inline(string $text, bool $html): string
    {
        return self::replace(self::INLINE, $text, static function (array $match) use ($html): string {
            [$tag, $inner] = match (true) {
                $match[1] !== '' => ['code', $match[1]],
                ($match[2] ?? '') !== '' => ['strong', self::inline($match[2], $html)],
                default => ['em', self::inline($match[3] ?? '', $html)],
            };

            return $html ? "<{$tag}>{$inner}</{$tag}>" : $inner;
        });
    }

    /** One kind of line end, so that $ matches at the end of every line. */
    private static function lines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /** @param  callable(array<int|string, string>): string  $with */
    private static function replace(string $pattern, string $text, callable $with): string
    {
        return preg_replace_callback($pattern, $with, $text) ?? $text;
    }
}
