<?php

namespace App\Domains\House;

use RuntimeException;

/** A failed read from Home Assistant, as a short code the screen has a text for (ADR 0077). Never what the other side sent. */
final class HouseFailure extends RuntimeException
{
    /**
     * @param  'unreachable'|'unauthorized'|'entity_missing'|'invalid_response'|'blocked_url'|'refused'  $reason
     */
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
