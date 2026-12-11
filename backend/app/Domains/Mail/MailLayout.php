<?php

namespace App\Domains\Mail;

/**
 * The shared look of every mail the dashboard sends: the colours, the IBM Plex Sans stack and the white card on a
 * warm background of the web app (frontend main.css). Table markup with inline CSS so Outlook and webmail render it;
 * a small style block adds a dark scheme where the client supports it. The callers pass HTML that is already escaped.
 */
final class MailLayout
{
    private const string FONT = "'IBM Plex Sans','Segoe UI',Helvetica,Arial,sans-serif";

    /**
     * Wraps the body of a mail in the dashboard card.
     *
     * @param  string  $heading  Escaped heading text.
     * @param  string  $bodyHtml  Escaped body HTML (paragraphs, quote).
     * @param  array{label: string, url: string}|null  $button  Raw label and URL; escaped here.
     * @param  string|null  $footer  Escaped small print under the card.
     */
    public static function wrap(string $heading, string $bodyHtml, ?array $button = null, ?string $footer = null): string
    {
        $font = self::FONT;
        $buttonHtml = '';
        if ($button !== null) {
            $label = e($button['label']);
            $url = e($button['url']);
            $buttonHtml = <<<HTML
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:20px 0 4px"><tr>
                  <td class="btn" bgcolor="#c2410c" style="background-color:#c2410c;border-radius:8px"><a href="{$url}" style="display:inline-block;padding:12px 20px;font-family:{$font};font-size:15px;font-weight:600;color:#ffffff;text-decoration:none">{$label}</a></td>
                </tr></table>
                HTML;
        }
        $footerHtml = $footer === null ? '' : <<<HTML
            <p class="muted" style="margin:16px 4px 0;font-family:{$font};font-size:12px;line-height:18px;color:#57534e">{$footer}</p>
            HTML;

        return <<<HTML
            <!doctype html>
            <html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
            <meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark">
            <style>
              @media (prefers-color-scheme: dark) {
                .page { background-color:#1c1917 !important; }
                .card { background-color:#292524 !important; border-color:#44403c !important; }
                .text, .text p, .text strong { color:#fafaf9 !important; }
                .muted { color:#a8a29e !important; }
                .quote { background-color:#3a332f !important; }
              }
            </style></head>
            <body class="page" style="margin:0;padding:0;background-color:#f5f3ef">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" class="page" bgcolor="#f5f3ef" style="background-color:#f5f3ef"><tr><td align="center" style="padding:24px 12px">
              <table role="presentation" width="560" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:560px">
                <tr><td style="padding:0 4px 12px;font-family:{$font};font-size:13px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:#c2410c">Dashboard</td></tr>
                <tr><td class="card" bgcolor="#ffffff" style="background-color:#ffffff;border:1px solid #e7e5e4;border-radius:12px;padding:24px">
                  <div class="text" style="font-family:{$font};font-size:15px;line-height:22px;color:#292524">
                    <h1 class="text" style="margin:0 0 12px;font-size:20px;line-height:26px;font-weight:600;color:#292524">{$heading}</h1>
                    {$bodyHtml}
                    {$buttonHtml}
                  </div>
                </td></tr>
                <tr><td>{$footerHtml}</td></tr>
              </table>
            </td></tr></table>
            </body></html>
            HTML;
    }

    /** A highlighted quote (a question, a reaction) in the card, with the orange bar of the app. */
    public static function quote(string $escapedHtml): string
    {
        return '<div class="quote" style="margin:12px 0;padding:10px 14px;background-color:#f5f3ef;border-left:3px solid #c2410c;border-radius:0 8px 8px 0">'.$escapedHtml.'</div>';
    }
}
