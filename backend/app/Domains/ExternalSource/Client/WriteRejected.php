<?php

namespace App\Domains\ExternalSource\Client;

/**
 * 400/422 on a write: the source refused the data. $remoteMessage is the source's own (Dutch) explanation,
 * shortened and cleaned; shown to the owner as the source's words.
 */
final class WriteRejected extends SourceRequestFailed
{
    public function __construct(public readonly string $remoteMessage, int $status)
    {
        parent::__construct(SourceError::Rejected, "HTTP {$status}");
    }
}
