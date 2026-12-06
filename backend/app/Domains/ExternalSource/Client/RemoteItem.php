<?php

namespace App\Domains\ExternalSource\Client;

/**
 * One record as a source returned it: id, version (its updatedAt, epoch ms), tombstone flag and the field values.
 * `changedAt` is the source's own server time of the last change (optional in contract 1.0). Sources that let
 * devices sync offline set it, because a device clock can be wrong; the sync cursor then follows it.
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
        public ?int $changedAt = null,
    ) {}

    /** The value the next `since` builds on: the source's change time, or the version without one. */
    public function cursorValue(): int
    {
        return $this->changedAt ?? $this->version;
    }
}
