<?php

namespace App\Domains\Microsoft;

use RuntimeException;

/**
 * A step of the Microsoft setup went wrong (ADR 0045). The code is shown to the owner as Dutch text; the detail is
 * what Microsoft said about it (code and message, never tokens), cut short.
 */
final class MicrosoftSetupFailed extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?string $detail = null)
    {
        parent::__construct($reason);
    }
}
