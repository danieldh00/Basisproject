<?php

namespace App\Domains\Report;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells a reporter that a question waits for them (ADR 0035): the code, the question and a link to the card. Sent from
 * the queued NotifyReporterOfQuestion job, so this mail itself is not queued again. With the Microsoft 365 koppeling
 * active (ADR 0045) a reply to this mail becomes a reaction on the card.
 */
final class OpenQuestionMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly string $title,
        public readonly ?string $question,
        public readonly ?string $askedBy,
        public readonly string $link,
        public readonly bool $canReplyByMail = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Dashboard: vraag over '.$this->code);
    }

    public function content(): Content
    {
        $code = e($this->code);
        $title = e($this->title);
        $link = e($this->link);
        $askedBy = $this->askedBy !== null ? ' van '.e($this->askedBy) : '';
        $question = $this->question !== null
            ? '<blockquote style="border-left:3px solid #c2410c;margin:0;padding:0 0 0 12px">'.nl2br(e($this->question)).'</blockquote>'
            : '<p>Kies een van de opties bij de melding.</p>';

        $footer = $this->canReplyByMail
            ? 'Je kunt ook op deze mail antwoorden, vanaf het adres van je dashboardaccount. Je antwoord komt dan als reactie bij de melding. Laat de TAK-code in het onderwerp staan.'
            : 'Antwoorden kan alleen in het dashboard, via de link hierboven. Reageren op deze mail doet niets.';

        return new Content(htmlString: <<<HTML
            <p>Er staat een vraag{$askedBy} voor je open bij melding <strong>{$code}</strong> ({$title}):</p>
            {$question}
            <p><a href="{$link}">Melding openen en antwoorden</a></p>
            <p style="color:#666;font-size:12px">{$footer}</p>
            HTML);
    }
}
