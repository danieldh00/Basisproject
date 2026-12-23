<?php

namespace App\Domains\Report;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * One push and one mail about everything that waited for a person (ADR 0091). Read at send time: what was answered or
 * judged meanwhile is left out. With one task left it is the ordinary notice about that task, so a question can still
 * be answered by mail.
 */
final class SendReportBundle implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @var list<string> */
    public const array USER_COLUMNS = ['id', 'name', 'email', 'role', 'blocked_at', 'deleted_at', 'notify_questions'];

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /** @param  list<array{report_id: string, kind: string}>  $items */
    public function __construct(public readonly string $userId, public readonly array $items) {}

    public function handle(ReportNotices $notices, ReportPush $push): void
    {
        $user = User::query()->select(self::USER_COLUMNS)->find($this->userId);
        if ($user === null) {
            return;
        }
        $open = $notices->open($user, $this->items);
        $only = $open->count() === 1 ? $open->first() : null;
        if ($only !== null) {
            $job = match ($only['kind']) {
                NoticeKind::Question => new NotifyReporterOfQuestion($only['report']->id, $user->id),
                NoticeKind::Testing => new NotifyReporterOfTesting($only['report']->id, $only['report']->test_round, $user->id),
                NoticeKind::Approved => new NotifyOfClaudeApproval($only['report']->id, $user->id),
            };
            $job->bundled = true;
            dispatch($job);

            return;
        }
        if ($open->isEmpty()) {
            return;
        }
        // Only on the first try: a retry is for the mail and must not make the phone buzz again.
        if ($this->attempts() <= 1) {
            try {
                $push->bundle($user, $open);
            } catch (Throwable $error) {
                Log::warning('Push voor bundel mislukt', ['error' => $error::class]);
            }
        }
        if ($user->email === '' || ! $user->notify_questions) {
            return;
        }
        $base = rtrim(config()->string('app.url'), '/');
        $lines = array_values($open->map(fn (array $item): array => [
            'kind' => $item['kind'],
            'code' => $item['report']->code,
            'title' => $item['report']->title,
            'link' => $base.'/projecten/'.$item['report']->project_id.'/melding/'.$item['report']->id,
        ])->all());

        Mail::to($user->email)->send(new ReportBundleMail($lines, $base.'/taken'));
    }
}
