<?php

namespace App\Domains\Microsoft\Inbound;

/**
 * Reads one mail from Graph (ADR 0045): who sent it, whether Microsoft vouches for the sender, which report it is about
 * and what the person wrote (without quoted text and signature). Pure functions on the Graph message array; nothing
 * here touches the database, so every rule can be tested alone.
 */
final class InboundMessage
{
    /** What is kept of a reply: a comment is shown on the card and read by builders. */
    public const int MAX_BODY = 4000;

    /**
     * @param  array<string, mixed>  $message
     */
    public static function from(array $message): ?string
    {
        $address = data_get($message, 'from.emailAddress.address');

        return is_string($address) && $address !== '' ? strtolower($address) : null;
    }

    /**
     * The mail was sent by the person it says it is from: no "sent on behalf of" and no other sender header.
     *
     * @param  array<string, mixed>  $message
     */
    public static function senderMatchesFrom(array $message): bool
    {
        $sender = data_get($message, 'sender.emailAddress.address');

        return is_string($sender) && self::from($message) === strtolower($sender);
    }

    /**
     * Automatic mail (out-of-office, bounces, lists): never a reply of a person, never answered.
     *
     * @param  list<array{name: string, value: string}>  $headers
     */
    public static function isAutomatic(array $headers): bool
    {
        $auto = self::header($headers, 'Auto-Submitted');
        if ($auto !== null && strtolower(trim($auto)) !== 'no') {
            return true;
        }
        $precedence = strtolower(trim(self::header($headers, 'Precedence') ?? ''));

        return self::header($headers, 'X-Auto-Response-Suppress') !== null || in_array($precedence, ['bulk', 'junk', 'list', 'auto_reply'], true);
    }

    /**
     * Microsoft's own verdict on the sender, taken from the first (topmost) header of this name: the one our own
     * mail system stamped last; a sender can only add headers below it. Accepted: DMARC passed for the domain in From,
     * or a mail from inside the organization (Microsoft sets AuthAs to Internal on mail it received from its own
     * tenant and removes that header from mail from the internet) from the domain of the shared mailbox.
     *
     * @param  list<array{name: string, value: string}>  $headers
     */
    public static function senderVerified(array $headers, string $from, string $mailboxDomain): bool
    {
        $domain = strtolower(substr((string) strrchr($from, '@'), 1));
        if ($domain === '') {
            return false;
        }
        $results = self::header($headers, 'Authentication-Results');
        if ($results !== null && self::dmarcPassedFor($results) === $domain) {
            return true;
        }

        return $domain === strtolower($mailboxDomain)
            && strtolower(trim(self::header($headers, 'X-MS-Exchange-Organization-AuthAs') ?? '')) === 'internal';
    }

    /**
     * The domain DMARC passed for, or null. The header is a list of results separated by `;` (RFC 8601): only the
     * result that starts with "dmarc=" counts, and it must name the domain itself. Two DMARC results are no verdict.
     */
    private static function dmarcPassedFor(string $results): ?string
    {
        $dmarc = array_values(array_filter(array_map(trim(...), explode(';', $results)), static fn (string $part): bool => preg_match('/^dmarc\s*=/i', $part) === 1));
        if (count($dmarc) !== 1 || preg_match('/^dmarc\s*=\s*pass(?=\s|$)/i', $dmarc[0]) !== 1) {
            return null;
        }

        return preg_match('/\sheader\.from=([^\s;]+)/i', $dmarc[0], $match) === 1 ? strtolower($match[1]) : null;
    }

    /**
     * The one report code in the subject, e.g. 7 for TAK-0007; null when there is none or more than one.
     */
    public static function reportNumber(string $subject): ?int
    {
        preg_match_all('/\bTAK-(\d{1,9})\b/i', $subject, $matches);
        $numbers = array_values(array_unique(array_map('intval', $matches[1])));

        return count($numbers) === 1 ? $numbers[0] : null;
    }

    /** True when the subject names more than one report. */
    public static function ambiguous(string $subject): bool
    {
        preg_match_all('/\bTAK-(\d{1,9})\b/i', $subject, $matches);

        return count(array_unique(array_map('intval', $matches[1]))) > 1;
    }

    /**
     * The text the person wrote: cut at the first sign of quoted text or a signature, without quote lines, control
     * characters and long runs of blank lines, at most MAX_BODY characters.
     */
    public static function cleanBody(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/[^\P{C}\n\t]+/u', '', $text);
        $kept = [];
        foreach (explode("\n", $text) as $line) {
            if (self::startsQuotedPart($line)) {
                break;
            }
            if (str_starts_with(ltrim($line), '>')) {
                continue;
            }
            $kept[] = rtrim($line);
        }
        $body = trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $kept)));
        if (mb_strlen($body) > self::MAX_BODY) {
            $body = rtrim(mb_substr($body, 0, self::MAX_BODY - 2)).' …';
        }

        return $body;
    }

    private static function startsQuotedPart(string $line): bool
    {
        $line = trim($line);

        return $line === '--'
            || preg_match('/^_{5,}$/', $line) === 1
            || preg_match('/^-{3,}\s*(original message|oorspronkelijk bericht|oorspronkelijke bericht)/i', $line) === 1
            || preg_match('/^(van|from|verzonden|sent|aan|to)\s*:/i', $line) === 1
            || preg_match('/^(on|op)\s.+\b(wrote|schreef)\b.*:$/i', $line) === 1
            || preg_match('/^(verzonden vanaf|sent from)\b/i', $line) === 1
            || preg_match('/^get outlook for\b/i', $line) === 1;
    }

    /**
     * @param  list<array{name: string, value: string}>  $headers
     */
    private static function header(array $headers, string $name): ?string
    {
        foreach ($headers as $header) {
            if (strcasecmp($header['name'], $name) === 0) {
                return $header['value'];
            }
        }

        return null;
    }

    /**
     * The internet message headers Graph returned, in the order of the mail (top first).
     *
     * @param  array<string, mixed>  $message
     * @return list<array{name: string, value: string}>
     */
    public static function headers(array $message): array
    {
        $headers = [];
        foreach (is_array($message['internetMessageHeaders'] ?? null) ? $message['internetMessageHeaders'] : [] as $header) {
            if (is_array($header) && is_string($header['name'] ?? null) && is_string($header['value'] ?? null)) {
                $headers[] = ['name' => $header['name'], 'value' => $header['value']];
            }
        }

        return $headers;
    }
}
