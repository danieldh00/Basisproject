<?php

namespace App\Domains\Report;

use App\Domains\Mail\MailLayout;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Everything that waited for one person in a single mail (ADR 0091): tests and questions, each with its own link. The
 * subject carries no TAK code, so a reply is never put on one of the tasks.
 */
final class ReportBundleMail extends Mailable
{
    /** @param  list<array{kind: NoticeKind, code: string, title: string, link: string}>  $lines */
    public function __construct(public readonly array $lines, public readonly string $overview) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Dashboard: '.self::summary(array_column($this->lines, 'kind')));
    }

    public function content(): Content
    {
        $body = '';
        foreach (NoticeKind::cases() as $kind) {
            $rows = array_filter($this->lines, fn (array $line): bool => $line['kind'] === $kind);
            if ($rows === []) {
                continue;
            }
            $items = implode('', array_map(
                fn (array $line): string => '<li style="margin:0 0 6px"><a href="'.e($line['link']).'">'.e($line['code']).'</a> '.e($line['title']).'</li>',
                $rows,
            ));
            $body .= '<p style="margin:12px 0 6px"><strong>'.e($kind->count(count($rows))).'</strong></p><ul style="margin:0 0 12px;padding-left:20px">'.$items.'</ul>';
        }

        return new Content(htmlString: MailLayout::wrap(
            heading: array_filter($this->lines, fn (array $line): bool => $line['kind'] !== NoticeKind::Approved) === [] ? 'Goedgekeurd door Claude' : 'Er wacht werk op je',
            bodyHtml: $body,
            button: ['label' => 'Taken openen', 'url' => $this->overview],
            footer: 'Antwoorden op deze mail kan niet, omdat er meer taken in staan. Open een taak via de link en antwoord daar.',
        ));
    }

    /**
     * "12 taken te testen, 3 vragen".
     *
     * @param  list<NoticeKind>  $kinds
     */
    public static function summary(array $kinds): string
    {
        $parts = [];
        foreach (NoticeKind::cases() as $kind) {
            $count = count(array_filter($kinds, fn (NoticeKind $one): bool => $one === $kind));
            if ($count > 0) {
                $parts[] = $kind->count($count);
            }
        }

        return implode(', ', $parts);
    }
}
