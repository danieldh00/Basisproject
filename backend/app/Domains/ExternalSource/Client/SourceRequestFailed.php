<?php

namespace App\Domains\ExternalSource\Client;

use RuntimeException;

/**
 * A request to a source failed. $detail is for the log only (status code, field name), never shown or stored.
 */
class SourceRequestFailed extends RuntimeException
{
    public function __construct(public readonly SourceError $reason, string $detail = '')
    {
        parent::__construct($reason->value.($detail === '' ? '' : ": {$detail}"));
    }
}
