<?php

namespace App\Domains\ExternalSource\Client;

/**
 * 412 on a write: someone changed the record at the source first. Carries the source's current item, if it sent one.
 */
final class VersionConflict extends SourceRequestFailed
{
    public function __construct(public readonly ?RemoteItem $current)
    {
        parent::__construct(SourceError::VersionConflict, 'HTTP 412');
    }
}
