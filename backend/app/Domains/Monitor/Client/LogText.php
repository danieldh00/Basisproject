<?php

namespace App\Domains\Monitor\Client;

/**
 * Cleans text that comes from a monitored application before it is stored or shown in a ticket (ADR 0071): the
 * contract says the application scrubs secrets itself, this is the second line. Control characters go, bearer
 * tokens and long token-like strings become [redacted], and the text is cut to size.
 */
final class LogText
{
    public static function clean(string $text, int $max): string
    {
        $text = preg_replace('/[^\P{C}\n\t]/u', '', $text) ?? '';
        $text = preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]+/i', '$1 [redacted]', $text) ?? $text;
        $text = preg_replace('/\b(password|passwd|secret|token|api[_-]?key|authorization)(["\']?\s*[:=]\s*["\']?)[^\s"\',;&]+/i', '$1$2[redacted]', $text) ?? $text;
        $text = preg_replace('/[A-Za-z0-9_\-]{32,}/', '[redacted]', $text) ?? $text;
        $text = trim($text);

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1).'…' : $text;
    }

    /** Same problem, same fingerprint: numbers, ids and spacing in the message do not count. */
    public static function fingerprint(string $message, ?string $given): string
    {
        if ($given !== null && $given !== '') {
            return substr(hash('sha256', mb_substr($given, 0, 200)), 0, 40);
        }
        $normal = mb_strtolower($message);
        $normal = preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/', '#', $normal) ?? $normal;
        $normal = preg_replace('/\d+/', '#', $normal) ?? $normal;
        $normal = preg_replace('/\s+/', ' ', $normal) ?? $normal;

        return substr(hash('sha256', mb_substr(trim($normal), 0, 300)), 0, 40);
    }
}
