<?php

namespace App\Domains\Microsoft\Inbound;

use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Microsoft\InboundMail;
use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Report\Report;
use App\Domains\Report\ReportException;
use App\Domains\Report\Reports;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Turns replies by mail into reactions on a report (ADR 0045). Reads the unread mail in the inbox of the shared mailbox
 * and accepts a mail only when ALL of this holds: it is not automatic, it comes from the login address of an active
 * owner or member, Microsoft vouches for that sender (DMARC or internal), the subject names exactly one report that
 * person may see, and there is text left after removing quotes. Builders read these reactions, so a forged one would
 * be an instruction to them: everything else is dropped. Only the Message-ID and the verdict are remembered, never the
 * text of an ignored mail, and nothing is ever sent back automatically (no loops, no confirmation for strangers).
 */
final class InboundMailPoller
{
    /** Most mails handled in one run; the rest waits for the next minute. */
    private const int BATCH = 20;

    public function __construct(private readonly GraphTokenProvider $tokens, private readonly Reports $reports) {}

    /**
     * @return int number of mails handled
     */
    public function run(): int
    {
        $connection = MicrosoftConnection::query()->where('stage', MicrosoftConnection::STAGE_VERIFIED)
            ->select(['id', 'mailbox'])->first();
        if ($connection === null) {
            return 0;
        }
        $mailbox = $connection->mailbox;
        try {
            $messages = $this->unread($mailbox);
        } catch (ConnectionException|RuntimeException $e) {
            Log::warning('Postvak lezen mislukt', ['error' => $e::class, 'message' => $e instanceof RuntimeException ? $e->getMessage() : null]);

            return 0;
        }
        $handled = 0;
        foreach ($messages as $message) {
            // One mail that fails must not hold up the rest; it stays unread and comes back next minute.
            try {
                $this->handle($mailbox, $message);
                $handled++;
            } catch (Throwable $e) {
                Log::warning('Mail verwerken mislukt', ['error' => $e::class]);
            }
        }
        MicrosoftConnection::query()->whereKey($connection->id)->update(['last_polled_at' => now()]);

        return $handled;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function unread(string $mailbox): array
    {
        $response = $this->graph()->withHeaders(['Prefer' => 'outlook.body-content-type="text"'])
            ->get('https://graph.microsoft.com/v1.0/users/'.rawurlencode($mailbox).'/mailFolders/inbox/messages', [
                '$filter' => 'isRead eq false',
                '$top' => self::BATCH,
                '$select' => 'id,subject,from,sender,internetMessageId,receivedDateTime,uniqueBody,internetMessageHeaders',
            ]);
        if ($response->status() === 401) {
            $this->tokens->forget();
        }
        if (! $response->successful()) {
            throw new RuntimeException('HTTP '.$response->status());
        }
        $value = $response->json('value');

        /** @var list<array<string, mixed>> $messages */
        $messages = is_array($value) ? array_values(array_filter($value, is_array(...))) : [];

        return $messages;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function handle(string $mailbox, array $message): void
    {
        $graphId = is_string($message['id'] ?? null) ? $message['id'] : null;
        $messageId = is_string($message['internetMessageId'] ?? null) && $message['internetMessageId'] !== ''
            ? mb_substr($message['internetMessageId'], 0, 300)
            : ($graphId === null ? null : 'graph:'.$graphId);
        if ($graphId === null || $messageId === null) {
            return;
        }
        if (! InboundMail::query()->where('message_id', $messageId)->exists()) {
            $received = is_string($message['receivedDateTime'] ?? null) ? $message['receivedDateTime'] : now()->toIso8601String();
            try {
                // The reaction and the Message-ID together or not at all: otherwise a crash in between gives the reaction twice.
                DB::transaction(function () use ($mailbox, $message, $messageId, $received): void {
                    [$result, $reportId] = $this->decide($mailbox, $message);
                    InboundMail::query()->create(['message_id' => $messageId, 'result' => $result, 'report_id' => $reportId, 'received_at' => $received]);
                });
            } catch (UniqueConstraintViolationException) {
                // Another run was faster; it handled this mail and its reaction is the one that stays.
            }
        }
        // Read mail is not looked at again. When this fails the mail stays unread, and the Message-ID stops a second reaction.
        $response = $this->graph()->patch('https://graph.microsoft.com/v1.0/users/'.rawurlencode($mailbox).'/messages/'.rawurlencode($graphId), ['isRead' => true]);
        if (! $response->successful()) {
            Log::warning('Mail als gelezen markeren mislukt', ['status' => $response->status()]);
        }
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array{0: string, 1: string|null} the verdict and the report it landed on
     */
    private function decide(string $mailbox, array $message): array
    {
        $headers = InboundMessage::headers($message);
        if (InboundMessage::isAutomatic($headers)) {
            return ['auto_reply', null];
        }
        $from = InboundMessage::from($message);
        $user = $from === null ? null : $this->userFor($from);
        if ($from === null || $user === null) {
            return ['unknown_sender', null];
        }
        $mailboxDomain = substr((string) strrchr($mailbox, '@'), 1);
        if (! InboundMessage::senderMatchesFrom($message) || ! InboundMessage::senderVerified($headers, $from, $mailboxDomain)) {
            return ['auth_failed', null];
        }
        $subject = is_string($message['subject'] ?? null) ? $message['subject'] : '';
        if (InboundMessage::ambiguous($subject)) {
            return ['ambiguous', null];
        }
        $number = InboundMessage::reportNumber($subject);
        if ($number === null) {
            return ['no_report', null];
        }
        $report = $this->reports->find($user, 'TAK-'.$number);
        if (! $report instanceof Report) {
            return ['no_access', null];
        }
        $text = data_get($message, 'uniqueBody.content');
        $body = InboundMessage::cleanBody(is_string($text) ? $text : '');
        if ($body === '') {
            return ['empty', $report->id];
        }
        try {
            $this->reports->comment($user, $report, $body, 'mail');
        } catch (ReportException) {
            return ['report_full', $report->id];
        }

        return ['accepted', $report->id];
    }

    /** The one active owner or member whose login address this is; builders and blocked or deleted accounts never. */
    private function userFor(string $address): ?User
    {
        $users = User::query()->select(['id', 'name', 'email', 'role', 'blocked_at', 'deleted_at'])
            ->whereRaw('lower(email) = ?', [$address])->whereNull('blocked_at')->whereNull('deleted_at')
            ->whereIn('role', ['owner', 'member'])->limit(2)->get();

        return $users->count() === 1 ? $users->first() : null;
    }

    private function graph(): PendingRequest
    {
        return Http::withToken($this->tokens->token())->acceptJson()->timeout(30);
    }
}
