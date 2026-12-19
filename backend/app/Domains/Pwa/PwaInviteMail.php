<?php

namespace App\Domains\Pwa;

use App\Domains\Mail\MailLayout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Invites someone to install the mobile app (ADR 0053): the link and how to put it on the home screen. Queued, because
 * only the queue container may reach Microsoft Graph.
 */
final class PwaInviteMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $url)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Dashboard: zet de app op je telefoon');
    }

    public function content(): Content
    {
        return new Content(htmlString: MailLayout::wrap(
            heading: 'Zet de app op je telefoon',
            bodyHtml: '<p style="margin:0 0 12px">Het dashboard heeft een app voor op je telefoon. Open de link hieronder op je telefoon, log in en zet de app op je beginscherm.</p>'
                .'<p style="margin:0 0 4px"><strong>iPhone</strong> (Safari): tik op Delen en kies <em>Zet op beginscherm</em>. Open de app daarna vanaf het icoon; alleen zo werken pushmeldingen.</p>'
                .'<p style="margin:0 0 12px"><strong>Android</strong> (Chrome): tik op het menu en kies <em>App installeren</em>.</p>'
                .'<p style="margin:0">Inloggen gaat met je gewone account en de code uit je authenticator-app. Heb je die nog niet ingesteld, doe dat dan eerst op een computer.</p>',
            button: ['label' => 'Open de app', 'url' => $this->url],
        ));
    }
}
