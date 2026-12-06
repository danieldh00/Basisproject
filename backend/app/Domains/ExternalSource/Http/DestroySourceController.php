<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\ExternalSource\ExternalSource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Removes a source and its mirror (a copy; the data stays at the source). Open changes are dropped with it.
 */
final class DestroySourceController
{
    public function __invoke(Request $request, string $source, AuditLog $audit): Response
    {
        $model = ExternalSource::findForApi($source);
        $model->delete();
        $audit->record('external_source.deleted', StoreSourceController::userId($request), ['source' => $model->name]);

        return response()->noContent();
    }
}
