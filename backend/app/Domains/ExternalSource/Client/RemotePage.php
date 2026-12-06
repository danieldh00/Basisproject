<?php

namespace App\Domains\ExternalSource\Client;

/**
 * One page of a collection list: items oldest change first, and the cursor for the next page (null = done).
 */
final readonly class RemotePage
{
    /**
     * @param  list<RemoteItem>  $items
     */
    public function __construct(public array $items, public ?string $nextCursor) {}
}
