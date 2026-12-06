<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Changes\ChangeAction;
use App\Domains\ExternalSource\Changes\ChangeQueue;
use App\Domains\ExternalSource\Changes\RecordRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Queues an update with the version the owner edited (If-Match at the source). 202 with the queued change.
 */
final class UpdateRecordController
{
    public function __invoke(UpdateRecordRequest $request, string $source, string $collection, string $record, RecordRules $rules, ChangeQueue $queue): JsonResponse
    {
        [$sourceModel, $model] = WritableCollection::find($source, $collection, 'writable');
        $found = ShowRecordController::find($model, $record);
        if ($found->deleted) {
            throw new NotFoundHttpException;
        }
        /** @var array<string, mixed> $data */
        $data = $request->validated('data');
        // Validated as a whole, stored as only what changed: the sender lays it over the newest mirror (RecordRules::updateBody).
        $values = RecordRules::changed($rules->validate($model, $data, $found->data), $found->data);
        if ($values === []) {
            throw ValidationException::withMessages(['data' => __('external_sources.no_changes')]);
        }
        $version = $request->validated('version');
        $change = $queue->queue($sourceModel, $model, ChangeAction::Update, $found->remote_id, $values, is_numeric($version) ? (int) $version : null, StoreSourceController::userId($request));

        return new JsonResponse(['data' => ChangeResource::make($change, $model->name)], 202);
    }
}
