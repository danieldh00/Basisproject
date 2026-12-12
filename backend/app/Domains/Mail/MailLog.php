<?php

namespace App\Domains\Mail;

use App\Domains\Report\Report;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Throwable;

/**
 * Writes the maillog (ADR 0049). Never throws: logging a mail must not fail the mail itself.
 */
final class MailLog
{
    public static function sent(SentMessage $message): void
    {
        self::write($message, MailLogEntry::SENT, null);
    }

    public static function failed(SentMessage $message, Throwable $e): void
    {
        self::write($message, MailLogEntry::FAILED, $e->getMessage());
    }

    private static function write(SentMessage $message, string $status, ?string $error): void
    {
        try {
            $original = $message->getOriginalMessage();
            $subject = $original instanceof Message ? $original->getHeaders()->get('Subject')?->getBodyAsString() ?? '' : '';
            $recipients = implode(', ', array_map(static fn (Address $a): string => $a->getAddress(), $message->getEnvelope()->getRecipients()));

            MailLogEntry::query()->create([
                'status' => $status,
                'recipients' => Str::limit($recipients, 497),
                'subject' => Str::limit($subject, 297),
                'report_id' => self::reportId($subject),
                'error' => $error === null ? null : Str::limit($error, 297),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Mails about a report carry its code (TAK-0001) in the subject. */
    private static function reportId(string $subject): ?string
    {
        if (preg_match('/TAK-(\d{1,9})/', $subject, $match) !== 1) {
            return null;
        }
        $id = Report::query()->where('number', (int) $match[1])->value('id');

        return is_string($id) ? $id : null;
    }
}
