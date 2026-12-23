<?php

namespace App\Domains\Report\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Report\ReportException;
use App\Domains\Report\ReportImage;
use App\Domains\Report\Reports;
use App\Domains\Report\ReportStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Writing in the dashboard: filing, replying, choosing an option, approving a test and (owner) changing the status (ADR 0029). */
final class ReportActionController
{
    use ReportHttp;

    public function store(StoreReportRequest $request, Reports $reports, AuditLog $audit): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validated();
        $projectId = $request->string('project')->toString();
        // Before decoding any image: no work for a project the user cannot see (create() checks again under lock).
        if (! $reports->canSeeProject($user, $projectId)) {
            return $this->refused(new ReportException('project_not_found'));
        }
        $raw = is_array($data['screenshots'] ?? null) ? $data['screenshots'] : [];
        $total = array_sum(array_map(static fn (mixed $base64): int => is_string($base64) ? strlen($base64) : 0, $raw));
        if ($total > StoreReportRequest::MAX_SCREENSHOT_BASE64) {
            return new JsonResponse(['message' => (string) __('reports.screenshots_too_large'), 'code' => 'screenshots_too_large'], 422);
        }
        $screenshots = [];
        foreach (array_values($raw) as $index => $base64) {
            $image = ReportImage::fromBase64(is_string($base64) ? $base64 : '', true);
            if (is_string($image)) {
                return new JsonResponse(['message' => 'Schermafbeelding '.($index + 1).': '.__('reports.'.$image), 'code' => $image], 422);
            }
            $screenshots[] = $image;
        }

        $page = $request->validated('page');
        $device = $request->validated('device');
        try {
            $report = $reports->create($user, $projectId, [
                'type' => $request->string('type')->toString(),
                'priority' => is_string($request->validated('priority')) ? $request->validated('priority') : 'normal',
                'title' => $request->string('title')->trim()->toString(),
                'body' => $request->string('body')->trim()->toString(),
                'page' => is_string($page) && trim($page) !== '' ? trim($page) : null,
                'device' => is_string($device) ? $device : null,
            ], $screenshots);
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record('reports.created', $user->id, ['report' => $report->id, 'screenshots' => count($screenshots)]);

        return new JsonResponse(['data' => $this->detail($reports, $user, $report)], 201);
    }

    public function comment(CommentReportRequest $request, string $report, Reports $reports, AuditLog $audit): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->visible($reports, $user, $report);
        try {
            $updated = $reports->comment($user, $found, $request->string('body')->trim()->toString());
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record('reports.commented', $user->id, ['report' => $found->id]);

        return new JsonResponse(['data' => $this->detail($reports, $user, $updated)]);
    }

    /** The reporter (or the owner) adds a screenshot to an open report, uploaded or pasted (ADR 0040). */
    public function attach(AddScreenshotRequest $request, string $report, Reports $reports, AuditLog $audit): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->visible($reports, $user, $report);
        // Refuse before decoding: no image work for someone else's report.
        if ($found->reporter_id !== $user->id && ! $user->isOwner()) {
            return $this->refused(new ReportException('reporter_only'));
        }
        $image = ReportImage::fromBase64($request->string('image')->toString(), true);
        if (is_string($image)) {
            return new JsonResponse(['message' => (string) __('reports.'.$image), 'code' => $image], 422);
        }
        $description = $request->validated('description');
        try {
            $updated = $reports->addScreenshot($user, $found, $image, is_string($description) ? $description : null);
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record('reports.screenshot_added', $user->id, ['report' => $found->id]);

        return new JsonResponse(['data' => $this->detail($reports, $user, $updated)], 201);
    }

    public function choose(ChooseOptionRequest $request, string $report, Reports $reports, AuditLog $audit): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->visible($reports, $user, $report);
        try {
            $updated = $reports->chooseOption($user, $found, $request->string('attachment')->toString());
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record('reports.option_chosen', $user->id, ['report' => $found->id, 'attachment' => $request->string('attachment')->toString()]);

        return new JsonResponse(['data' => $this->detail($reports, $user, $updated)]);
    }

    /** "Akkoord" or "Niet goed" of the reporter, a tester or the owner on a task to test (ADR 0074, 0076). */
    public function verdict(ReportVerdictRequest $request, string $report, Reports $reports, AuditLog $audit): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->visible($reports, $user, $report);
        $approved = $request->validated('verdict') === 'approve';
        $round = $request->integer('round');
        try {
            $updated = $approved
                ? $reports->approve($user, $found, $round)
                : $reports->refuseTest($user, $found, $round, $request->string('reason')->trim()->toString());
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record($approved ? 'reports.approved' : 'reports.test_refused', $user->id, ['report' => $found->id, 'round' => $round]);

        return new JsonResponse(['data' => $this->detail($reports, $user, $updated)]);
    }

    /** "Akkoord intrekken" of the owner or a tester, on an approval by a person or by Claude (ADR 0094). */
    public function withdraw(Request $request, string $report, Reports $reports, AuditLog $audit): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->visible($reports, $user, $report);
        try {
            $updated = $reports->withdrawApproval($user, $found);
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record('reports.approval_withdrawn', $user->id, ['report' => $found->id, 'round' => $updated->test_round]);

        return new JsonResponse(['data' => $this->detail($reports, $user, $updated)]);
    }

    public function status(ReportStatusRequest $request, string $report, Reports $reports, AuditLog $audit): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->visible($reports, $user, $report);
        $to = $request->validated('status') === 'rejected' ? ReportStatus::Rejected : ReportStatus::Accepted;
        $reason = $request->validated('reason');
        try {
            $updated = $reports->setStatus($user, $found, $to, null, $to === ReportStatus::Rejected && is_string($reason) ? trim($reason) : null);
        } catch (ReportException $exception) {
            return $this->refused($exception);
        }
        $audit->record('reports.status_changed', $user->id, ['report' => $found->id, 'to' => $to->value]);

        return new JsonResponse(['data' => $this->detail($reports, $user, $updated)]);
    }
}
