<?php

namespace App\Domains\ExternalSource\Client;

/**
 * One record as a source returned it: id, version (its updatedAt, epoch ms), tombstone flag and the field values.
 */
final readonly class RemoteItem
{
    /**
     * @param  array<string, mixed>  $data  only fields the collection describes in /meta
     */
    public function __construct(
        public string $id,
        public int $version,
        public bool $deleted,
        public array $data,
    ) {}
}
