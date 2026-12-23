<?php

namespace App\Domains\Report;

use App\Domains\Microsoft\MicrosoftConnection;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells one person they were tagged in a comment (ADR 0088): push to the app and a mail, the mail on the same switch as
 * the open question. Read at send time: nothing is sent to someone who lost access to the project meanwhile.
 */
final class NotifyMentioned implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $commentId, public readonly string $recipientId) {}

    public function handle(Reports $reports, ReportPush $push): void
    {
        $comment = ReportComment::query()->select(ReportComment::COLUMNS)->find($this->commentId);
        $report = $comment === null ? null : Report::query()->select(Report::COLUMNS)->find($comment->report_id);
        if ($comment === null || $report === null) {
            return;
        }
        $user = User::query()->select(['id', 'name', 'email', 'role', 'blocked_at', 'deleted_at', 'notify_questions'])->find($this->recipientId);
        if ($user === null || $user->blocked_at !== null || $user->deleted_at !== null || ! $reports->canSeeProject($user, $report->project_id)) {
            return;
        }
        $author = $comment->user_id === null ? null : User::query()->whereKey($comment->user_id)->value('name');
        $author = is_string($author) ? $author : 'Iemand';
        // Only on the first try: a retry is for the mail and must not make the phone buzz again.
        if ($this->attempts() <= 1) {
            try {
                $push->mention($report, $user, $author, $comment);
            } catch (Throwable $error) {
                Log::warning('Push voor tag mislukt', ['error' => $error::class]);
            }
        }
        if ($user->email === '' || ! $user->notify_questions) {
            return;
        }
        $link = rtrim(config()->string('app.url'), '/').'/projecten/'.$report->project_id.'/melding/'.$report->id;

        Mail::to($user->email)->send(new MentionMail($report->code, $report->title, $comment->body, $author, $link, MicrosoftConnection::verifiedMailbox() !== null));
    }
}
