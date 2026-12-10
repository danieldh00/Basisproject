<?php

namespace App\Domains\Microsoft\Setup;

use App\Domains\Audit\AuditLog;
use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Microsoft\MicrosoftFlow;
use App\Domains\Microsoft\MicrosoftSetupFailed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verifies the scope of the app (ADR 0045) and only then marks the connection verified, so mail goes out and comes in
 * through it. Exchange needs minutes to apply a new role assignment: while the shared mailbox is not reachable yet, the
 * job comes back (up to 12 times, two minutes apart) before it gives up and asks the owner to check again.
 */
final class VerifyMicrosoftConnectionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    private const int MAX_ATTEMPTS = 12;

    public function __construct(public readonly ?string $userId = null, public readonly int $attempt = 1) {}

    public function handle(ScopeVerifier $verifier, AuditLog $audit): void
    {
        $connection = MicrosoftConnection::query()
            ->select(['id', 'tenant_id', 'client_id', 'client_secret', 'mailbox', 'admin_address', 'stage', 'error', 'error_detail', 'verified_at'])
            ->first();
        if ($connection === null || $connection->stage === MicrosoftConnection::STAGE_GRAPH) {
            MicrosoftFlow::done();

            return;
        }
        try {
            $verifier->verify($connection);
        } catch (MicrosoftSetupFailed $e) {
            if ($e->reason === 'verify_pending' && $this->attempt < self::MAX_ATTEMPTS) {
                self::dispatch($this->userId, $this->attempt + 1)->delay(now()->addMinutes(2));

                return;
            }
            Log::warning('Microsoft-koppeling controle mislukt', ['reason' => $e->reason, 'attempt' => $this->attempt]);
            $connection->stage = MicrosoftConnection::STAGE_MAILBOX;
            $connection->error = $e->reason;
            $connection->error_detail = $e->detail === null ? null : mb_substr($e->detail, 0, 300);
            $connection->save();
            MicrosoftFlow::fail($e->reason, $e->detail);

            return;
        }
        $connection->stage = MicrosoftConnection::STAGE_VERIFIED;
        $connection->error = null;
        $connection->error_detail = null;
        $connection->verified_at = now()->toImmutable();
        $connection->save();
        $audit->record('microsoft.verified', $this->userId, ['mailbox' => $connection->mailbox]);
        MicrosoftFlow::done();
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Microsoft-koppeling controle mislukt', ['error' => $e === null ? null : $e::class]);
        MicrosoftFlow::fail('unexpected');
    }
}
