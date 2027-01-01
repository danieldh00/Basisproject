<?php

namespace App\Domains\Report;

use App\Domains\Mail\MailLayout;
use App\Support\TextMarks;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells the reporter or a tester that Claude approved a request after its own test (ADR 0094), with the test report. */
final class ClaudeApprovalMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly string $title,
        public readonly string $account,
        public readonly string $testReport,
        public readonly string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Dashboard: '.$this->code.' is goedgekeurd door Claude');
    }

    public function content(): Content
    {
        $code = e($this->code);
        $title = e($this->title);
        $account = e($this->account);

        return new Content(htmlString: MailLayout::wrap(
            heading: "{$code} goedgekeurd door Claude",
            bodyHtml: "<p style=\"margin:0 0 12px\">Claude heeft namens {$account} melding <strong>{$code}</strong> ({$title}) getest en goedgekeurd:</p>"
                .MailLayout::quote(TextMarks::html($this->testReport)),
            button: ['label' => 'Melding openen', 'url' => $this->link],
            footer: 'Klopt het niet? Kies in het dashboard "Toch niet goed". De eigenaar en testers kunnen het akkoord ook intrekken. Een antwoord op deze mail verandert het akkoord niet.',
        ));
    }
}
