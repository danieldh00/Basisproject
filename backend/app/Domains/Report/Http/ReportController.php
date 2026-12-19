<?php

namespace App\Domains\Report\Http;

use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Reading tasks in the dashboard: the Taken screen, one conversation and its images (ADR 0029, 0056). */
final class ReportController
{
    use ReportHttp;

    /** The Taken screen shows every task of every project; the list of one answer is capped. */
    private const int LIST_LIMIT = 300;

    public function index(ListReportsRequest $request, Reports $reports): JsonResponse
    {
        $statuses = match ($request->validated('status')) {
            'closed' => [ReportStatus::Done, ReportStatus::Rejected],
            'all' => ReportStatus::cases(),
            default => [],
        };
        $project = $request->validated('project');

        return new JsonResponse(['data' => $reports->list($this->user($request), $statuses, null, is_string($project) ? $project : null, self::LIST_LIMIT)]);
    }

    /** Number of open questions waiting for the signed-in user: the counter next to Taken in the menu. */
    public function waiting(Request $request, Reports $reports): JsonResponse
    {
        return new JsonResponse(['data' => ['count' => $reports->waitingCount($this->user($request))]]);
    }

    public function show(Request $request, string $report, Reports $reports): JsonResponse
    {
        $user = $this->user($request);

        return new JsonResponse(['data' => $this->detail($reports, $user, $this->visible($reports, $user, $report))]);
    }

    /**
     * One screenshot or mockup option. The bytes were re-encoded on upload (png, jpeg or webp only); served with the
     * stored type, nosniff and a CSP that allows nothing, so even a mislabelled file cannot run as a page.
     */
    public function attachment(Request $request, string $report, string $attachment, Reports $reports): Response
    {
        $user = $this->user($request);
        $image = $reports->image($this->visible($reports, $user, $report), $attachment);
        abort_if($image === null, 404, (string) __('team.not_found'));

        return new Response($image['data'], 200, [
            'Content-Type' => $image['mime'],
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=300', // short: access can be withdrawn, the image cannot
        ]);
    }
}
