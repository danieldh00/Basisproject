<?php

namespace App\Domains\Mail;

use App\Domains\Microsoft\MicrosoftConnection;
use Illuminate\Mail\MailManager;

/**
 * Mail manager that follows the Microsoft 365 koppeling (ADR 0045): while the configured default mailer is the `log`
 * placeholder and a verified koppeling exists, mail goes through `graph`. Without this the koppeling in Instellingen
 * could be verified while every mail still ended up in the container log (MAIL_MAILER stayed `log`).
 * An explicitly configured mailer (anything but `log`) always wins.
 */
final class DefaultMailManager extends MailManager
{
    public function getDefaultDriver(): string
    {
        $driver = parent::getDefaultDriver();
        if ($driver === 'log' && MicrosoftConnection::verifiedMailbox() !== null) {
            return 'graph';
        }

        return $driver;
    }
}
