<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\ExternalCollection;

/**
 * The API shape of a collection: its /meta description (fields drive the generated table and form) and sync state.
 */
final class CollectionResource
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(ExternalCollection $collection, int $count): array
    {
        return [
            'name' => $collection->name,
            'label' => $collection->label,
            'writable' => $collection->meta['writable'],
            'creatable' => $collection->meta['creatable'],
            'deletable' => $collection->meta['deletable'],
            'count' => $count,
            'synced_at' => $collection->synced_at?->utc()->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function make(ExternalCollection $collection, int $count): array
    {
        return [
            ...self::summary($collection, $count),
            'title_field' => $collection->meta['titleField'],
            'contract_version' => $collection->contract_version,
            'fields' => $collection->fields(),
        ];
    }
}
