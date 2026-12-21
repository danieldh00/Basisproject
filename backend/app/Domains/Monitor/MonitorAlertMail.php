<?php

namespace App\Domains\Monitor;

use App\Domains\Mail\MailLayout;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the addresses of a monitor that it went down, recovered or found an urgent log entry (ADR 0071). Sent from the
 * queued check job, so this mail itself is not queued again.
 */
final class MonitorAlertMail extends Mailable
{
    /** @param  list<string>  $lines  plain text lines, escaped here */
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $heading,
        public readonly array $lines,
        public readonly string $link,
        public readonly string $buttonLabel,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        $body = implode('', array_map(static fn (string $line): string => '<p style="margin:0 0 12px">'.e($line).'</p>', $this->lines));

        return new Content(htmlString: MailLayout::wrap(
            heading: e($this->heading),
            bodyHtml: $body,
            button: ['label' => $this->buttonLabel, 'url' => $this->link],
            footer: 'Je krijgt deze mail omdat dit adres bij de monitor staat. Aanpassen kan in het dashboard onder Status.',
        ));
    }
}
