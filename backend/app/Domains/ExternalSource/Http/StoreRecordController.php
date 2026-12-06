<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Changes\ChangeAction;
use App\Domains\ExternalSource\Changes\ChangeQueue;
use App\Domains\ExternalSource\Changes\RecordRules;
use Illuminate\Http\JsonResponse;

/**
 * Queues a new record for the source. 202: the record appears in the mirror once the source accepted it.
 */
final class StoreRecordController
{
    public function __invoke(StoreRecordRequest $request, string $source, string $collection, RecordRules $rules, ChangeQueue $queue): JsonResponse
    {
        [$sourceModel, $model] = WritableCollection::find($source, $collection, 'creatable');
        /** @var array<string, mixed> $data */
        $data = $request->validated('data');
        $values = $rules->validate($model, $data);
        $change = $queue->queue($sourceModel, $model, ChangeAction::Create, null, $values, null, StoreSourceController::userId($request));

        return new JsonResponse(['data' => ChangeResource::make($change, $model->name)], 202);
    }
}
