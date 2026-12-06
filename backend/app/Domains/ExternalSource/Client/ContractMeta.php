<?php

namespace App\Domains\ExternalSource\Client;

/**
 * A validated /meta answer. Collections are normalized arrays (see MetaParser) as stored in external_collections.meta.
 */
final readonly class ContractMeta
{
    /**
     * @param  list<array<string, mixed>>  $collections
     */
    public function __construct(
        public string $contractVersion,
        public string $app,
        public string $appVersion,
        public array $collections,
    ) {}
}
