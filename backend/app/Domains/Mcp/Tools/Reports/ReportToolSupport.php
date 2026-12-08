<?php

namespace App\Domains\Mcp\Tools\Reports;

use App\Domains\Report\Report;
use App\Domains\Report\ReportException;
use App\Domains\Report\Reports;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Shared steps of the report tools (ADR 0028): the acting user, the report it may see, and refused rules as a readable
 * tool error.
 */
trait ReportToolSupport
{
    /** The signed-in user; /mcp always has one (auth:api runs first). */
    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    /** The report the user may see, or a tool error. */
    private function report(Request $request, Reports $reports, string $reference): Report|Response
    {
        return $reports->find($this->actor($request), $reference) ?? Response::error((string) __('reports.not_found'));
    }

    private function refused(ReportException $exception): Response
    {
        return Response::error($exception->text());
    }
}
