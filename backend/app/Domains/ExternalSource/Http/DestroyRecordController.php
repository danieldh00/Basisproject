<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Changes\ChangeAction;
use App\Domains\ExternalSource\Changes\ChangeQueue;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Queues a delete with If-Match. The source writes a tombstone; the next sync shows it as deleted.
 */
final class DestroyRecordController
{
    public function __invoke(DestroyRecordRequest $request, string $source, string $collection, string $record, ChangeQueue $queue): JsonResponse
    {
        [$sourceModel, $model] = WritableCollection::find($source, $collection, 'deletable');
        $found = ShowRecordController::find($model, $record);
        if ($found->deleted) {
            throw new NotFoundHttpException;
        }
        $version = $request->validated('version');
        $change = $queue->queue($sourceModel, $model, ChangeAction::Delete, $found->remote_id, null, is_numeric($version) ? (int) $version : null, StoreSourceController::userId($request));

        return new JsonResponse(['data' => ChangeResource::make($change, $model->name)], 202);
    }
}
