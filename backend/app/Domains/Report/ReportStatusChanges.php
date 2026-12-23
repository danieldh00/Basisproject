<?php

namespace App\Domains\Report;

use App\Domains\Project\ProjectMembers;
use App\Domains\Project\ProjectWork;
use App\Domains\Team\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The status rules of a report (see Reports for the rules in words): who may set which status, a linked pull request, the
 * verdict on a test (ADR 0074), and who is notified. Used through Reports.
 */
final class ReportStatusChanges
{
    public function __construct(
        private readonly ProjectMembers $members,
        private readonly ReportTasks $tasks,
        private readonly ReportThread $thread,
        private readonly ProjectWork $projects,
    ) {}

    /**
     * Changes the status as a builder or the owner. Members change a status only by answering (comment).
     *
     * @param  array{instructions: ?string, url: ?string}|null  $test  required to set "te testen" (ADR 0074); calling it
     *                                                                 again replaces the instructions and drops an approval
     */
    public function setStatus(User $user, Report $report, ReportStatus $to, ?string $version, ?string $reason, ?array $test = null): Report
    {
        if ($user->role === UserRole::Member) {
            throw new ReportException('status_not_allowed');
        }
        if ($to === ReportStatus::Building) {
            return $this->startBuilding($user, $report);
        }

        return DB::transaction(function () use ($user, $report, $to, $version, $reason, $test): Report {
            $locked = $this->thread->lock($report);
            $from = $locked->status;
            if ($from === $to && $to !== ReportStatus::Testing) {
                throw new ReportException('status_unchanged', ['status' => $to->label()]);
            }
            if ($from->isFinal() || $to->isFinal()) {
                $this->refuseGithub($locked); // the issue decides open or closed; the open statuses are ours (ADR 0031)
            }
            if ($from->isFinal()) {
                // Only the owner reopens, and only to accepted.
                if (! $user->isOwner() || $to !== ReportStatus::Accepted) {
                    throw new ReportException('final', ['status' => $from->label()]);
                }
                $locked->version = null;
                $locked->rejection_reason = null;
            } elseif ($to === ReportStatus::Accepted) {
                // The owner may end an open question by hand (the reporter left). A report a builder session dropped
                // halfway ("in bouw") or whose PR was closed unmerged ("PR open") may go back to accepted by the owner
                // or a builder; a builder always says why (the reason becomes part of the status line). Otherwise it
                // stays stuck.
                $handBack = in_array($from, [ReportStatus::Building, ReportStatus::PrOpen, ReportStatus::Testing], true);
                if (! $handBack && ! ($user->isOwner() && $from === ReportStatus::Question)) {
                    throw new ReportException('never_accepted');
                }
                if ($handBack && ! $user->isOwner() && ($reason === null || trim($reason) === '')) {
                    throw new ReportException('hand_back_reason_required');
                }
                if ($from === ReportStatus::PrOpen) {
                    // The PR was closed unmerged: forget it, so "PR open" needs a new link-pr. The conversation keeps it.
                    $locked->pr_number = null;
                    $locked->pr_url = null;
                }
            }

            if (in_array($to, [ReportStatus::PrOpen, ReportStatus::Testing, ReportStatus::Done], true) && $from === ReportStatus::Question) {
                throw new ReportException('answer_question_first'); // same rule as linkPr: never close a question silently
            }
            if ($to === ReportStatus::Testing) {
                if (! in_array($from, [ReportStatus::Building, ReportStatus::PrOpen, ReportStatus::Testing], true)) {
                    throw new ReportException('testing_after_build', ['status' => $from->label()]);
                }
                $instructions = trim($test['instructions'] ?? '');
                if ($instructions === '') {
                    throw new ReportException('test_instructions_required');
                }
                $url = trim($test['url'] ?? '');
                $locked->test_instructions = $instructions;
                $locked->test_url = $url === '' ? null : $url;
                $locked->test_round++;
            }
            if ($to === ReportStatus::PrOpen && $locked->pr_number === null) {
                throw new ReportException('link_pr_first');
            }
            if ($to === ReportStatus::Done) {
                // A task without reporter (the owner's own, a GitHub issue) needs no version (ADR 0057).
                if (($version === null || $version === '') && $locked->reporter_id !== null) {
                    throw new ReportException('version_required');
                }
                $locked->version = $version === '' ? null : $version;
            }
            if ($to === ReportStatus::Rejected) {
                if ($reason === null || $reason === '') {
                    throw new ReportException('reason_required');
                }
                $locked->rejection_reason = $reason;
            }
            $this->changeStatus($locked, $user, $to, $to === ReportStatus::Done ? $version : $reason);
            $locked->save();

            return $locked;
        });
    }

    /**
     * Claims a report for building: from "akkoord", or from "vraag open" once the owner has decided the build may go on
     * (the reporter's or owner's answer normally puts it back to "akkoord", but a decision can be missed). The row lock
     * makes the claim atomic: a second session finds "in bouw" and gets "already_taken".
     */
    private function startBuilding(User $user, Report $report): Report
    {
        return DB::transaction(function () use ($user, $report): Report {
            $locked = $this->thread->lock($report);
            $from = $locked->status;
            if (! in_array($from, [ReportStatus::Accepted, ReportStatus::Question, ReportStatus::Testing], true)) {
                throw new ReportException($from->isFinal() ? 'final' : 'already_taken', ['status' => $from->label()]);
            }
            $this->changeStatus($locked, $user, ReportStatus::Building, null);
            $locked->save();

            return $locked;
        });
    }

    /**
     * Links a pull request (number or github.com URL) and moves accepted, open question or building to PR open. The
     * PR itself shows the build went on, so an open question is closed by linking (the status line says so).
     */
    public function linkPr(User $user, Report $report, int $number, ?string $url): Report
    {
        if ($user->role === UserRole::Member) {
            throw new ReportException('status_not_allowed');
        }

        return DB::transaction(function () use ($user, $report, $number, $url): Report {
            $locked = $this->thread->lock($report);
            if ($locked->status->isFinal()) {
                throw new ReportException('final', ['status' => $locked->status->label()]);
            }
            if ($locked->pr_number === $number && $locked->pr_url === $url && $locked->status === ReportStatus::PrOpen) {
                return $locked; // Same PR again: nothing changes, so a retry stays idempotent.
            }
            $locked->pr_number = $number;
            $locked->pr_url = $url;
            $this->thread->addComment($locked, $user, 'status', 'PR #'.$number.' gekoppeld'.($url !== null ? ': '.$url : '').'.');
            if ($locked->status !== ReportStatus::PrOpen) {
                $this->changeStatus($locked, $user, ReportStatus::PrOpen, null);
            }
            $locked->save();

            return $locked;
        });
    }

    /**
     * "Akkoord" (ADR 0074): the reporter, a tester or the owner tried the change out in the dashboard and it is good. Stores who and
     * when; the task stays "te testen" (approved, waiting for release) until a builder sets it to done.
     *
     * @param  int  $round  the test round the person looked at; a newer build refuses the verdict
     */
    public function approve(User $user, Report $report, int $round): Report
    {
        return DB::transaction(function () use ($user, $report, $round): Report {
            $locked = $this->lockForVerdict($user, $report, $round);
            if ($locked->approved_at !== null) {
                return $locked; // A double tap keeps the first approval.
            }
            $this->recordApproval($locked, $user, 'dashboard', null);

            return $locked;
        });
    }

    /**
     * Claude approves a request it tested itself, through MCP (ADR 0094). Stores the same approval as the button, plus the
     * test report as a comment. Tells the reporter and the testers. Approving again changes nothing.
     *
     * @param  int|null  $round  the test round Claude tested, when it says so; a newer build then refuses the approval
     * @return array{report: Report, new: bool}
     */
    public function approveThroughMcp(User $user, Report $report, string $testReport, string $notTested, ?string $commit, ?int $round): array
    {
        return DB::transaction(function () use ($user, $report, $testReport, $notTested, $commit, $round): array {
            $locked = $this->lockForClaude($user, $report, $round);
            if ($locked->approved_at !== null) {
                return ['report' => $locked, 'new' => false];
            }
            $this->thread->refuseWhenFull($locked);
            $body = "## Testverslag van Claude\n\n{$testReport}\n\n## Niet getest\n\n{$notTested}".($commit === null ? '' : "\n\nGeteste commit: `{$commit}`");
            $comment = $this->thread->addComment($locked, $user, 'comment', $body, true, 'mcp');
            $this->recordApproval($locked, $user, 'mcp', $comment->id);
            $reportId = $locked->id;
            foreach ($this->testRecipients($locked) as $recipientId) {
                DB::afterCommit(static fn () => NotifyOfClaudeApproval::dispatch($reportId, $recipientId));
            }

            return ['report' => $locked, 'new' => true];
        });
    }

    /**
     * Takes an approval back in the dashboard (ADR 0094), as long as the task is not done. The task waits for a verdict
     * again; Claude cannot approve this test round any more, a person can.
     */
    public function withdrawApproval(User $user, Report $report): Report
    {
        return DB::transaction(function () use ($user, $report): Report {
            if (ReportThread::via($user) !== 'dashboard') {
                throw new ReportException('verdict_dashboard_only');
            }
            $locked = $this->thread->lock($report);
            if (! $this->mayWithdraw($user, $locked)) {
                throw new ReportException('withdraw_not_allowed');
            }
            if ($locked->status !== ReportStatus::Testing || $locked->approved_at === null) {
                throw new ReportException('no_approval', ['status' => $locked->status->label()]);
            }
            $this->clearApproval($locked);
            $locked->refused_round = $locked->test_round;
            $this->thread->addComment($locked, $user, 'status', ReportThread::APPROVAL_PREFIX.' ingetrokken.', false);
            $locked->save();

            return $locked;
        });
    }

    /** Who may take an approval back: the owner and the testers of the project (ADR 0094). */
    public function mayWithdraw(User $user, Report $report): bool
    {
        return $user->isOwner() || ($user->role === UserRole::Member && $this->members->isTester($user->id, $report->project_id));
    }

    /** The one place that stores an approval, for the button and for MCP. */
    private function recordApproval(Report $locked, User $user, string $via, ?string $commentId): void
    {
        $locked->approved_by = $user->id;
        $locked->approved_at = CarbonImmutable::now();
        $locked->approved_via = $via;
        $locked->approval_comment_id = $commentId;
        $this->thread->addComment($locked, $user, 'status', ReportThread::APPROVAL_PREFIX.' van de test.', false, $via);
        $locked->save();
    }

    private function clearApproval(Report $report): void
    {
        $report->approved_by = null;
        $report->approved_at = null;
        $report->approved_via = null;
        $report->approval_comment_id = null;
    }

    /**
     * "Niet goed" (ADR 0074): the reason becomes a comment and the task goes back to accepted with high priority, so a
     * builder picks it up again. Also possible after an approval, as long as it is not done.
     */
    public function refuseTest(User $user, Report $report, int $round, string $reason): Report
    {
        return DB::transaction(function () use ($user, $report, $round, $reason): Report {
            $locked = $this->lockForVerdict($user, $report, $round);
            $this->thread->refuseWhenFull($locked);
            $this->thread->addComment($locked, $user, 'comment', 'Niet goed: '.$reason);
            $this->changeStatus($locked, $user, ReportStatus::Accepted, null);
            $locked->priority = 'high';
            $locked->refused_round = $locked->test_round;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Who may approve or refuse this task: the owner, or a member who filed it or is tester of its project (ADR 0076);
     * never a builder. Says nothing about the connection: lockForVerdict() refuses every token.
     *
     * @param  list<string>|null  $testerOf  the user's tester projects, when the caller has them already (a list of tasks)
     */
    public function mayJudge(User $user, Report $report, ?array $testerOf = null): bool
    {
        if ($user->isOwner()) {
            return true;
        }

        return $user->role === UserRole::Member
            && ($report->reporter_id === $user->id || ($testerOf === null
                ? $this->members->isTester($user->id, $report->project_id)
                : in_array($report->project_id, $testerOf, true)));
    }

    /**
     * The gate of a verdict with the buttons. A token means the AI connection (MCP), which has its own gate
     * (lockForClaude). Then only someone who may judge this task.
     */
    private function lockForVerdict(User $user, Report $report, int $round): Report
    {
        if (ReportThread::via($user) !== 'dashboard') {
            throw new ReportException('verdict_dashboard_only');
        }
        $locked = $this->thread->lock($report);
        if (! $this->mayJudge($user, $locked)) {
            throw new ReportException('verdict_not_allowed');
        }
        if ($locked->status !== ReportStatus::Testing) {
            throw new ReportException('not_testing', ['status' => $locked->status->label()]);
        }
        if ($locked->test_round !== $round) {
            throw new ReportException('test_changed');
        }

        return $locked;
    }

    /**
     * The gate of an approval through MCP (ADR 0094): the owner's account or a builder, in a project they see and where
     * the owner switched it on, and never over the refusal of a person on the same test round.
     */
    private function lockForClaude(User $user, Report $report, ?int $round): Report
    {
        if (! in_array($user->role, [UserRole::Owner, UserRole::Builder], true)) {
            throw new ReportException('mcp_approval_role');
        }
        $locked = $this->thread->lock($report);
        if (! $user->isOwner() && ! $this->members->isMember($user->id, $locked->project_id)) {
            throw new ReportException('not_found');
        }
        if (! $this->projects->claudeMayApprove($locked->project_id)) {
            throw new ReportException('mcp_approval_off');
        }
        // The status value, not the Dutch label: that is what set-request-status takes.
        $status = $locked->status->value;
        if ($locked->refused_round !== null && $locked->refused_round === $locked->test_round && ! $locked->status->isFinal()) {
            throw new ReportException('refused_by_person', ['status' => $status]);
        }
        if ($locked->status !== ReportStatus::Testing) {
            throw new ReportException('mcp_approval_status', ['status' => $status]);
        }
        if ($round !== null && $locked->test_round !== $round) {
            throw new ReportException('test_changed');
        }

        return $locked;
    }

    public function changeStatus(Report $report, User $user, ReportStatus $to, ?string $note): void
    {
        $text = ReportThread::statusLine($report->status, $to, $note);
        $report->status = $to;
        // An approval belongs to the build that was tested (ADR 0074): only finishing keeps it.
        if ($to !== ReportStatus::Done) {
            $this->clearApproval($report);
        }
        $this->tasks->applyBoard($report);
        // Closing (done/rejected) always works, also at the line cap: otherwise a full report stays open forever.
        $this->thread->addComment($report, $user, 'status', $text, ! $to->isFinal());
        if ($to === ReportStatus::Testing) {
            $reportId = $report->id;
            $round = $report->test_round;
            $recipients = $this->testRecipients($report);
            foreach ($recipients as $recipientId) {
                DB::afterCommit(fn () => NotifyReporterOfTesting::dispatch($reportId, $round, $recipientId));
            }
        }
        if ($to === ReportStatus::Question) {
            // Reporter and owner (ADR 0044), never the one who asks. Dispatched only after the commit, because the unique
            // lock is taken on dispatch and must not outlive a rollback; a minute late, because the question text is
            // often written right after the status (ADR 0035).
            $reportId = $report->id;
            $ownerId = User::query()->where('role', UserRole::Owner->value)->value('id');
            $recipients = [];
            foreach ([$report->reporter_id, $ownerId] as $candidate) {
                if (is_string($candidate)) {
                    $recipients[$candidate] = $candidate;
                }
            }
            foreach ($recipients as $recipientId) {
                if ($recipientId !== $user->id) {
                    DB::afterCommit(fn () => NotifyReporterOfQuestion::dispatch($reportId, $recipientId)->delay(now()->addMinute()));
                }
            }
        }
    }

    /**
     * Who has to test (ADR 0074): the reporter plus the testers of the project (ADR 0076), also when that is the account
     * that set the status (the owner's own connector does the building then). The owner is told only when there is no
     * tester to do it: for their own request, or for a task nobody filed. They may still judge every test.
     *
     * @return list<string>
     */
    private function testRecipients(Report $report): array
    {
        /** @var list<string> $recipients */
        $recipients = User::query()->whereIn('id', $this->members->testerIdsOf($report->project_id))
            ->where('role', UserRole::Member->value)->whereNull('blocked_at')->whereNull('deleted_at')
            ->orderBy('id')->pluck('id')->all();
        $ownerId = User::query()->where('role', UserRole::Owner->value)->value('id');
        $reporterId = $report->reporter_id ?? $ownerId;
        if (is_string($reporterId) && ($reporterId !== $ownerId || $recipients === [])) {
            $recipients[] = $reporterId;
        }

        return array_values(array_unique($recipients));
    }

    /** A GitHub task follows its issue (ADR 0017): title, text and open or closed are changed there. */
    public function refuseGithub(Report $report): void
    {
        if ($report->github_issue_number !== null) {
            throw new ReportException('github_managed', ['number' => $report->github_issue_number]);
        }
    }
}
