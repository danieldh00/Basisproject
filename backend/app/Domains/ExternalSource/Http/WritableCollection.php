<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalSource;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Looks up the source and collection of a write and checks the flags /meta gave (writable, creatable, deletable).
 */
final class WritableCollection
{
    /**
     * @return array{0: ExternalSource, 1: ExternalCollection}
     */
    public static function find(string $source, string $collection, string $flag): array
    {
        $sourceModel = ExternalSource::findForApi($source);
        $model = ExternalCollection::findActive($sourceModel->id, $collection);
        if (($model->meta[$flag] ?? false) !== true) {
            // 405: the source does not allow this on the collection; the same answer the source itself gives.
            throw new HttpException(405, __('external_sources.not_allowed'));
        }

        return [$sourceModel, $model];
    }
}
