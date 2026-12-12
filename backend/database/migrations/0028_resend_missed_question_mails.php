<?php

use App\Domains\Report\NotifyReporterOfQuestion;
use App\Domains\Report\ReportStatus;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-off catch-up: until the mailer followed the Microsoft 365 koppeling, mail about an open question only reached the
 * container log. Queues the mail again for every report that is still on "vraag open", to the reporter and the owner,
 * never to the one who opened the question. Data only, no schema change; runs once, so nothing is mailed twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ownerId = User::query()->where('role', 'owner')->value('id');
        $reports = DB::table('reports')->where('status', ReportStatus::Question->value)->get(['id', 'reporter_id']);

        foreach ($reports as $report) {
            $reportId = $report->id;
            if (! is_string($reportId)) {
                continue;
            }
            $openerId = DB::table('report_comments')->where('report_id', $reportId)->where('kind', 'status')
                ->orderByDesc('created_at')->orderByDesc('id')->value('user_id');
            $recipients = [];
            foreach ([$report->reporter_id, $ownerId] as $candidate) {
                if (is_string($candidate) && $candidate !== $openerId) {
                    $recipients[$candidate] = $candidate;
                }
            }
            foreach ($recipients as $recipientId) {
                NotifyReporterOfQuestion::dispatch($reportId, $recipientId)->delay(now()->addMinute());
            }
        }
    }

    public function down(): void {}
};
