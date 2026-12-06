<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalRecord;
use App\Domains\ExternalSource\ExternalSource;
use Illuminate\Http\JsonResponse;

final class ShowRecordController
{
    public function __invoke(string $source, string $collection, string $record): JsonResponse
    {
        $model = ExternalCollection::findActive(ExternalSource::findForApi($source)->id, $collection);
        $found = self::find($model, $record);

        return new JsonResponse(['data' => RecordResource::make($found, RecordQuery::openChanges($model, collect([$found]))->get($found->remote_id))]);
    }

    /** The mirrored record $remoteId of $collection, or ModelNotFoundException (404). */
    public static function find(ExternalCollection $collection, string $remoteId): ExternalRecord
    {
        return ExternalRecord::query()->select(ExternalRecord::COLUMNS)
            ->where('collection_id', $collection->id)->where('remote_id', $remoteId)->firstOrFail();
    }
}
