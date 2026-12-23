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
        if ($exception->key === 'project_not_found') {
            // The MCP text points to project codes; on screen the project comes from a list.
            return new JsonResponse(['message' => (string) __('reports.project_unavailable'), 'code' => $exception->key], 404);
        }

        // May see the report but not do this: a refusal of rights, like owner_only.
        $status = in_array($exception->key, ['choose_not_allowed', 'reporter_only', 'verdict_not_allowed', 'verdict_dashboard_only', 'withdraw_not_allowed'], true) ? 403 : 422;

        return new JsonResponse(['message' => $exception->text(), 'code' => $exception->key], $status);
    }

    /**
     * The conversation as the dashboard shows it, plus whether to offer "Akkoord" and "Niet goed" (ADR 0076) and "Akkoord
     * intrekken" (ADR 0094). Those flags are only for the screen: MCP does not return them and the service checks the
     * rights again.
     *
     * @return array<string, mixed>
     */
    private function detail(Reports $reports, User $user, Report $report): array
    {
        return [...$reports->detail($report, $user), 'may_judge' => $reports->mayJudge($user, $report), 'may_withdraw' => $reports->mayWithdraw($user, $report)];
    }
}
