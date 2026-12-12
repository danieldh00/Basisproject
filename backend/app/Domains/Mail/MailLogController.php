<?php

namespace App\Domains\Mail;

use App\Domains\Report\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/mail-log (owner only, Instellingen → Maillog, ADR 0049): the latest send attempts, newest first, optionally
 * only the failed ones. Not in RestrictMembers, so members get 403.
 */
final class MailLogController
{
    private const int LIMIT = 200;

    public function __invoke(Request $request): JsonResponse
    {
        $failedOnly = $request->query('status') === MailLogEntry::FAILED;

        $query = MailLogEntry::query()
            ->select(['id', 'status', 'recipients', 'subject', 'report_id', 'error', 'created_at'])
            ->orderByDesc('created_at')
            ->limit(self::LIMIT);
        if ($failedOnly) {
            $query->where('status', MailLogEntry::FAILED);
        }
        $entries = $query->get();

        $ids = $entries->pluck('report_id')->filter()->unique()->values()->all();
        /** @var array<string, Report> $reports */
        $reports = $ids === [] ? [] : Report::query()->select(['id', 'number', 'project_id'])->whereIn('id', $ids)->get()->keyBy('id')->all();

        return new JsonResponse(['data' => $entries->map(static function (MailLogEntry $entry) use ($reports): array {
            $report = $entry->report_id === null ? null : ($reports[$entry->report_id] ?? null);

            return [
                'id' => $entry->id,
                'status' => $entry->status,
                'recipients' => $entry->recipients,
                'subject' => $entry->subject,
                'error' => $entry->error,
                'created_at' => $entry->created_at->toIso8601String(),
                'report' => $report === null ? null : ['id' => $report->id, 'code' => $report->code, 'project_id' => $report->project_id],
            ];
        })->values()->all()]);
    }
}
