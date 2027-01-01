<?php

namespace App\Domains\Report;

use App\Domains\Mail\MailLayout;
use App\Support\TextMarks;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Asks the reporter or a tester to try a change out (ADR 0074): what to check, where, and a link to the card where "Akkoord" and
 * "Niet goed" are. Sent from the queued NotifyReporterOfTesting job.
 */
final class TestRequestMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly string $title,
        public readonly string $instructions,
        public readonly ?string $testUrl,
        public readonly string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Dashboard: '.$this->code.' staat klaar om te testen');
    }

    public function content(): Content
    {
        $code = e($this->code);
        $title = e($this->title);
        $where = $this->testUrl === null ? '' : '<p style="margin:0 0 12px">Testen op: <a href="'.e($this->testUrl).'">'.e($this->testUrl).'</a></p>';

        return new Content(htmlString: MailLayout::wrap(
            heading: "{$code} testen",
            bodyHtml: "<p style=\"margin:0 0 12px\">Melding <strong>{$code}</strong> ({$title}) staat klaar om te testen. Controleer dit:</p>"
                .MailLayout::quote(TextMarks::html($this->instructions)).$where,
            button: ['label' => 'Akkoord of niet goed geven', 'url' => $this->link],
            footer: 'Akkoord geven kan alleen in het dashboard, via de knop hierboven. Een antwoord per mail telt niet als akkoord.',
        ));
    }
}
