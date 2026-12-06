<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Drops a failed or conflicting change: the source keeps its own version. The audit log keeps the trail.
 */
final class DismissChangeController
{
    public function __invoke(Request $request, string $source, string $change, AuditLog $audit): Response
    {
        $model = OpenChange::find($source, $change);
        $model->delete();
        $audit->record('external_source.change_dismissed', StoreSourceController::userId($request), ['request_id' => $model->request_id, 'action' => $model->action->value, 'remote_id' => $model->remote_id]);

        return response()->noContent();
    }
}
