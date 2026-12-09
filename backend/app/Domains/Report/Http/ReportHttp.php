<?php

namespace App\Domains\Report\Http;

use App\Domains\Report\Report;
use App\Domains\Report\ReportException;
use App\Domains\Report\Reports;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Shared by the report controllers: the signed-in user, the visible report and how a refusal reads. */
trait ReportHttp
{
    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** The report if the user may see it; a report of another project does not exist for them (404). */
    private function visible(Reports $reports, User $user, string $id): Report
    {
        $report = $reports->find($user, $id);
        abort_if($report === null, 404, (string) __('team.not_found'));

        return $report;
    }

    private function refused(ReportException $exception): JsonResponse
    {
        $status = $exception->key === 'project_not_found' ? 404 : 422;

        return new JsonResponse(['message' => $exception->text(), 'code' => $exception->key], $status);
    }

    /**
     * The conversation as the dashboard shows it, plus whether the user filed it.
     *
     * @return array<string, mixed>
     */
    private function detail(Reports $reports, User $user, Report $report): array
    {
        return [...$reports->detail($report), 'mine' => $report->reporter_id === $user->id];
    }
}
