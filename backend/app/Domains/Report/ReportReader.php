<?php

namespace App\Domains\Report;

use App\Domains\Project\ProjectMembers;
use App\Domains\Project\ProjectWork;
use App\Domains\Team\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Reads reports for the acting user: which projects they see, the lists and counters, one report with its conversation
 * and the images. Changes nothing. Used through Reports.
 */
final class ReportReader
{
    public function __construct(
        private readonly ProjectMembers $members,
        private readonly ProjectWork $projects,
        private readonly ReportTasks $tasks,
        private readonly ReportMentions $mentions,
        private readonly ReportThread $thread,
    ) {}

    /**
     * Ids of the projects the user may see, or null for every project (the owner).
     *
     * @return list<string>|null
     */
    public function visibleProjectIds(User $user): ?array
    {
        return $user->isOwner() ? null : $this->members->projectIdsOf($user->id);
    }

    /**
     * The projects the user may report on, as "PRJ-0003 Naam", for a "project not found" answer.
     *
     * @return list<string>
     */
    public function projectChoices(User $user): array
    {
        return $this->projects->choices($this->visibleProjectIds($user));
    }

    /** How many tasks still need work, in projects the user sees: the same tasks the Taken screen shows by default. */
    public function openCount(User $user): int
    {
        $query = Report::query()->whereIn('status', ReportStatus::OPEN)->whereNotIn('project_id', $this->projects->archivedIds());
        $projects = $this->visibleProjectIds($user);
        if ($projects !== null) {
            $query->whereIn('project_id', $projects);
        }

        return $query->count();
    }

    /**
     * How many open questions and tests wait for this user, in projects they still see (menu counter, ADR 0035, 0074).
     * A task nobody filed is tested by the owner; a tester gets every test of their projects (ADR 0076).
     */
    public function waitingCount(User $user): int
    {
        $testerOf = $this->tasks->testerProjectIds($user);
        $query = Report::query()->whereNotIn('project_id', $this->projects->archivedIds())->where(static function (Builder $any) use ($user, $testerOf): void {
            $any->where(static fn (Builder $asked) => $asked->where('status', ReportStatus::Question->value)->where('reporter_id', $user->id))
                ->orWhere(static function (Builder $test) use ($user, $testerOf): void {
                    $test->where('status', ReportStatus::Testing->value)->whereNull('approved_at')
                        ->where(static function (Builder $tester) use ($user, $testerOf): void {
                            $tester->where('reporter_id', $user->id)->orWhereIn('project_id', $testerOf);
                            if ($user->isOwner()) {
                                $tester->orWhereNull('reporter_id');
                            }
                        });
                });
        });
        $projects = $this->visibleProjectIds($user);
        if ($projects !== null) {
            $query->whereIn('project_id', $projects);
        }

        return $query->count();
    }

    /** Whether the user may see the project; a project that is not shared counts as not existing (ADR 0026). */
    public function canSeeProject(User $user, string $projectId): bool
    {
        $projects = $this->visibleProjectIds($user);

        return $projects === null || in_array($projectId, $projects, true);
    }

    /** The report behind TAK-0001 or an id, if the user may see it. */
    public function find(User $user, string $reference): ?Report
    {
        $reference = trim($reference);
        $query = Report::query()->select(Report::COLUMNS);
        if (preg_match('/^TAK-(\d{1,9})$/i', $reference, $match) === 1) {
            $query->where('number', (int) $match[1]);
        } elseif (Str::isUuid($reference)) {
            $query->whereKey(strtolower($reference));
        } else {
            return null;
        }
        $projects = $this->visibleProjectIds($user);
        if ($projects !== null) {
            $query->whereIn('project_id', $projects);
        }
        // Reading back stays possible for people; for a builder a stopped project has no work.
        if ($user->role === UserRole::Builder) {
            $query->whereNotIn('project_id', $this->projects->archivedIds());
        }

        return $query->first();
    }

    /**
     * Reports of the visible projects, most recently changed first. An archived project only when asked for by id, and
     * never for a builder.
     *
     * @param  list<ReportStatus>  $statuses  empty = the open statuses
     * @return list<array<string, mixed>>
     */
    public function list(User $user, array $statuses, ?CarbonImmutable $since, ?string $projectId, int $limit = 100): array
    {
        $values = $statuses === [] ? ReportStatus::OPEN : array_map(static fn (ReportStatus $status): string => $status->value, $statuses);
        $query = Report::query()->select(Report::COLUMNS)->whereIn('status', $values);
        $projects = $this->visibleProjectIds($user);
        if ($projects !== null) {
            $query->whereIn('project_id', $projects);
        }
        if ($projectId !== null) {
            $query->where('project_id', $projectId);
        }
        if ($projectId === null || $user->role === UserRole::Builder) {
            $query->whereNotIn('project_id', $this->projects->archivedIds());
        }
        if ($since !== null) {
            $query->where('updated_at', '>', $since);
        }
        $reports = $query->orderByDesc('updated_at')->orderByDesc('number')->limit($limit)->get();

        $codes = $this->projectCodes($reports->pluck('project_id')->unique()->values()->all());
        $comments = ReportComment::query()->selectRaw('report_id, count(*) as total')->whereIn('report_id', $reports->pluck('id'))
            ->where('kind', 'comment')->groupBy('report_id')->pluck('total', 'report_id');

        $reporters = User::query()->whereIn('id', $reports->pluck('reporter_id')->merge($reports->pluck('approved_by'))->filter()->unique()->values())->pluck('name', 'id');

        $testerOf = $this->tasks->testerProjectIds($user);

        return array_values($reports->map(function (Report $report) use ($codes, $comments, $user, $reporters, $testerOf): array {
            $count = $comments[$report->id] ?? 0;
            $reporter = $report->reporter_id === null ? null : ($reporters[$report->reporter_id] ?? null);

            $approver = $report->approved_by === null ? null : ($reporters[$report->approved_by] ?? null);

            return [
                ...$this->summary($report, $codes),
                'approval' => self::approval($report, is_string($approver) ? $approver : null),
                'comments' => is_numeric($count) ? (int) $count : 0,
                'mine' => $report->reporter_id === $user->id,
                'reporter' => is_string($reporter) ? $reporter : null,
                'waiting_on' => self::waitingOn($report, $user, $testerOf),
            ];
        })->all());
    }

    /**
     * One report with its conversation and the metadata of its images (not the images themselves).
     *
     * @return array<string, mixed>
     */
    public function detail(Report $report, User $viewer): array
    {
        $comments = ReportComment::query()->select(ReportComment::COLUMNS)->where('report_id', $report->id)
            ->orderBy('created_at')->orderBy('id')->get();
        $attachments = ReportAttachment::query()->select(ReportAttachment::META_COLUMNS)->where('report_id', $report->id)
            ->orderBy('created_at')->orderBy('id')->get();
        $userIds = $comments->pluck('user_id')->merge($attachments->pluck('user_id'))->push($report->reporter_id)->push($report->approved_by)->filter()->unique()->values();
        $users = User::query()->select(['id', 'name', 'role'])->whereIn('id', $userIds)->get()->keyBy('id');
        $name = static fn (?string $id): ?string => $id === null ? null : $users->get($id)?->name;
        $role = static fn (?string $id): ?string => $id === null ? null : $users->get($id)?->role->value;
        $question = $this->thread->openQuestion($report, $comments);
        $people = $this->mentions->people($report->project_id);

        return [
            ...$this->summary($report, $this->projectCodes([$report->project_id])),
            'body' => $report->body,
            'test' => $report->status !== ReportStatus::Testing ? null : [
                'url' => $report->test_url,
                'instructions' => $report->test_instructions,
                'round' => $report->test_round,
                'claude_may_approve' => $this->projects->claudeMayApprove($report->project_id),
            ],
            'approval' => self::approval($report, $name($report->approved_by)),
            'reporter' => $name($report->reporter_id),
            'mine' => $report->reporter_id === $viewer->id,
            'waiting_on' => self::waitingOn($report, $viewer, $this->tasks->testerProjectIds($viewer)),
            'task_id' => $this->tasks->taskIdOf($report),
            'open_question' => $question === null ? null : [
                'body' => $question['body'],
                'asked_by' => $name($question['asker']->user_id),
                'asked_by_role' => $role($question['asker']->user_id),
                'via' => $question['asker']->via,
                'asked_at' => $question['asker']->created_at->toIso8601String(),
                // The owner's reply also answers a question someone else (a builder) opened (ADR 0041).
                'owner_answers' => $role($question['opener']->user_id) !== UserRole::Owner->value,
            ],
            // Who can be tagged with @name in a comment (ADR 0088). Names only.
            'people' => $people->map(static fn (User $person): array => ['name' => $person->name, 'you' => $person->id === $viewer->id])->values()->all(),
            'comments' => $comments->map(static fn (ReportComment $comment): array => [
                'id' => $comment->id,
                'kind' => $comment->kind,
                'author' => $name($comment->user_id),
                'author_role' => $role($comment->user_id),
                'via' => $comment->via,
                'body' => $comment->body,
                'mentions' => $comment->kind === 'comment' ? ReportMentions::tags($comment->body, $people) : [],
                'created_at' => $comment->created_at->toIso8601String(),
            ])->values()->all(),
            'attachments' => $attachments->map(static fn (ReportAttachment $attachment): array => [
                'id' => $attachment->id,
                'kind' => $attachment->kind,
                'label' => $attachment->label,
                'title' => $attachment->title,
                'artifact_url' => $attachment->artifact_url,
                'mime' => $attachment->mime,
                'width' => $attachment->width,
                'height' => $attachment->height,
                'author' => $name($attachment->user_id),
                'created_at' => $attachment->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Who has to act on an open question: `you` when the viewer filed the report (they answer), `reporter` for everyone
     * else. Null when no question is open (ADR 0033) and for a task nobody filed: its "vraag open" is the owner's own
     * "wacht" column, not a question to someone (ADR 0057). A task to test (ADR 0074) waits for its reporter until it is
     * approved; without reporter it waits for the owner. For a tester of the project (ADR 0076) it is always `you`.
     *
     * @param  list<string>  $testerOf  ids of the projects the viewer is tester of (ReportTasks::testerProjectIds)
     */
    public static function waitingOn(Report $report, User $viewer, array $testerOf): ?string
    {
        if ($report->status === ReportStatus::Testing) {
            if ($report->approved_at !== null) {
                return null;
            }
            if (in_array($report->project_id, $testerOf, true)) {
                return 'you';
            }
            if ($report->reporter_id === null) {
                return $viewer->isOwner() ? 'you' : null;
            }

            return $report->reporter_id === $viewer->id ? 'you' : 'reporter';
        }
        if ($report->status !== ReportStatus::Question || $report->reporter_id === null) {
            return null;
        }

        return $report->reporter_id === $viewer->id ? 'you' : 'reporter';
    }

    /**
     * The approval of a task to test (ADR 0074): waiting or approved, with who and when. Null for a task that is not in
     * testing and was never approved. A release gate outside the dashboard reads this: add fields, never rename or remove
     * one. How it was given (ADR 0094): approved_via is dashboard or mcp, connection_account the account the AI
     * connection belongs to, and test_report_comment_id the comment with Claude's test report.
     *
     * @return array{state: string, approved_by: string|null, approved_at: string|null, approved_via: string|null, connection_account: string|null, test_report_comment_id: string|null}|null
     */
    private static function approval(Report $report, ?string $approver): ?array
    {
        if ($report->approved_at === null && $report->status !== ReportStatus::Testing) {
            return null;
        }

        // Everything approved before approved_via existed was approved with the button.
        $via = $report->approved_at === null ? null : ($report->approved_via ?? 'dashboard');

        return [
            'state' => $report->approved_at === null ? 'waiting' : 'approved',
            'approved_by' => $approver,
            'approved_at' => $report->approved_at?->toIso8601String(),
            'approved_via' => $via,
            'connection_account' => $via === 'mcp' ? $approver : null,
            'test_report_comment_id' => $via === 'mcp' ? $report->approval_comment_id : null,
        ];
    }

    /**
     * The approval of one report, for a writer that answers with it.
     *
     * @return array<string, string|null>|null
     */
    public function approvalOf(Report $report): ?array
    {
        $approver = $report->approved_by === null ? null : User::query()->whereKey($report->approved_by)->value('name');

        return self::approval($report, is_string($approver) ? $approver : null);
    }

    /**
     * The images of a report, oldest first, with their raw bytes, within a byte budget: options go first (the reporter
     * chooses from them), then screenshots. What does not fit is counted in "skipped"; the detail still lists it.
     *
     * @return array{images: list<array{label: string|null, title: string|null, kind: string, mime: string, data: string}>, skipped: int}
     */
    public function images(Report $report, int $limit, int $maxBytes): array
    {
        $all = ReportAttachment::query()->select(['id', 'kind', 'size'])->where('report_id', $report->id)
            ->orderBy('created_at')->orderBy('id')->limit($limit)->get();
        $chosen = [];
        $budget = $maxBytes;
        foreach ($all->sortBy(static fn (ReportAttachment $attachment): int => $attachment->kind === 'option' ? 0 : 1) as $attachment) {
            if ($attachment->size <= $budget) {
                $chosen[] = $attachment->id;
                $budget -= $attachment->size;
            }
        }

        $images = ReportAttachment::query()->select(['kind', 'label', 'title', 'mime', 'content'])->whereIn('id', $chosen)
            ->orderBy('created_at')->orderBy('id')->get()
            ->map(static fn (ReportAttachment $attachment): array => [
                'label' => $attachment->label,
                'title' => $attachment->title,
                'kind' => $attachment->kind,
                'mime' => $attachment->mime,
                'data' => (string) base64_decode($attachment->content, true),
            ])->all();

        return ['images' => array_values($images), 'skipped' => $all->count() - count($chosen)];
    }

    /**
     * The raw image of one attachment of a report, or null when it does not belong to that report.
     *
     * @return array{mime: string, data: string}|null
     */
    public function image(Report $report, string $attachmentId): ?array
    {
        $attachment = ReportAttachment::query()->select(['mime', 'content'])->where('report_id', $report->id)
            ->whereKey($attachmentId)->first();
        if ($attachment === null) {
            return null;
        }

        $data = base64_decode($attachment->content, true);

        return $data === false ? null : ['mime' => $attachment->mime, 'data' => $data];
    }

    /**
     * @param  array<mixed>  $projectIds
     * @return array<string, string>
     */
    private function projectCodes(array $projectIds): array
    {
        return $this->projects->labels($projectIds);
    }

    /**
     * @param  array<string, string>  $codes
     * @return array<string, mixed>
     */
    private function summary(Report $report, array $codes): array
    {
        return [
            'id' => $report->id,
            'project_id' => $report->project_id,
            'code' => $report->code,
            'project' => $codes[$report->project_id] ?? null,
            'type' => match ($report->type) {
                null => null,
                'bug' => 'bug',
                default => 'wens',
            },
            'priority' => match ($report->priority) {
                null => null,
                'low' => 'laag',
                'high' => 'hoog',
                default => 'normaal',
            },
            'status' => $report->status->label(),
            'reported' => $report->reporter_id !== null,
            'title' => $report->title,
            // Set when the title comes from a GitHub issue, so from anyone who can open one there (ADR 0017).
            'github_issue_number' => $report->github_issue_number,
            'page' => $report->page,
            'device' => match ($report->device) {
                'phone' => 'telefoon',
                'pc' => 'pc',
                default => null,
            },
            'pr' => $report->pr_number === null ? null : ['number' => $report->pr_number, 'url' => $report->pr_url],
            'version' => $report->version,
            'rejection_reason' => $report->rejection_reason,
            'created_at' => $report->created_at->toIso8601String(),
            'updated_at' => $report->updated_at->toIso8601String(),
        ];
    }
}
