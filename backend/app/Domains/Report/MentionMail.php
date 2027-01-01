<?php

namespace App\Domains\Report;

use App\Domains\Mail\MailLayout;
use App\Support\TextMarks;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells someone they were tagged in a comment (ADR 0088), with the comment and a link to the task. */
final class MentionMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly string $title,
        public readonly string $comment,
        public readonly string $author,
        public readonly string $link,
        public readonly bool $canReplyByMail = false,
    ) {}

    public function envelope(): Envelope
    {
        // The code in the subject is what a reply by mail is matched on (ADR 0045).
        return new Envelope(subject: 'Dashboard: je bent getagd bij '.$this->code);
    }

    public function content(): Content
    {
        $code = e($this->code);
        $title = e($this->title);
        $author = e($this->author);
        $footer = $this->canReplyByMail
            ? 'Je kunt ook op deze mail antwoorden, vanaf het adres van je dashboardaccount. Je antwoord komt dan als reactie bij de taak. Laat de TAK-code in het onderwerp staan.'
            : 'Reageren kan alleen in het dashboard, via de knop hierboven. Antwoorden op deze mail doet niets.';

        return new Content(htmlString: MailLayout::wrap(
            heading: "Getagd bij {$code}",
            bodyHtml: "<p style=\"margin:0 0 12px\">{$author} heeft je getagd in een reactie bij <strong>{$code}</strong> ({$title}):</p>"
                .MailLayout::quote(TextMarks::html($this->comment)),
            button: ['label' => 'Taak openen', 'url' => $this->link],
            footer: $footer,
        ));
    }
}
