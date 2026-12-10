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
 * One poll of the admin's sign-in (ADR 0045). Waiting: queue itself again. Signed in: the admin token lives in this job
 * only (memory), is used for the step and is gone afterwards: the Graph step makes the app and asks for the Exchange
 * sign-in, the Exchange step makes the mailbox and scope and starts the verification.
 */
final class PollMicrosoftLoginJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly ?string $userId = null) {}

    public function handle(DeviceLogin $login, GraphProvisioner $graph, ExchangeProvisioner $exchange, AuditLog $audit): void
    {
        $pending = MicrosoftFlow::pendingLogin();
        if ($pending === null) {
            return;
        }
        $isGraph = $pending['step'] === MicrosoftFlow::GRAPH_LOGIN;
        if (time() >= $pending['expires_at']) {
            MicrosoftFlow::fail('login_expired');

            return;
        }
        try {
            $result = $login->poll($isGraph ? DeviceLogin::GRAPH_CLIENT : DeviceLogin::EXCHANGE_CLIENT, $pending['device_code']);
            if ($result['token'] === null) {
                self::dispatch($this->userId)->delay(now()->addSeconds($pending['interval'] + ($result['status'] === 'slow_down' ? 5 : 0)));

                return;
            }
            if ($isGraph) {
                MicrosoftFlow::busy(MicrosoftFlow::GRAPH_BUSY);
                $connection = $graph->provision($result['token'], $pending['settings']['mailbox']);
                $audit->record('microsoft.app_created', $this->userId, ['client' => $connection->client_id]);
                StartMicrosoftLoginJob::dispatch(MicrosoftFlow::EXCHANGE_LOGIN, $connection->mailbox, $this->userId);

                return;
            }
            MicrosoftFlow::busy(MicrosoftFlow::EXCHANGE_BUSY);
            $connection = MicrosoftConnection::query()
                ->select(['id', 'tenant_id', 'client_id', 'service_principal_id', 'mailbox', 'admin_address', 'stage'])
                ->first();
            if ($connection === null) {
                throw new MicrosoftSetupFailed('graph_failed', 'De app ontbreekt; begin opnieuw.');
            }
            $exchange->provision($result['token'], $connection);
            $connection->stage = MicrosoftConnection::STAGE_MAILBOX;
            $connection->save();
            $audit->record('microsoft.mailbox_scoped', $this->userId, ['mailbox' => $connection->mailbox]);
            MicrosoftFlow::busy(MicrosoftFlow::VERIFYING);
            VerifyMicrosoftConnectionJob::dispatch($this->userId)->delay(now()->addSeconds(30));
        } catch (MicrosoftSetupFailed $e) {
            Log::warning('Microsoft-koppeling stap mislukt', ['reason' => $e->reason]);
            MicrosoftFlow::fail($e->reason, $e->detail);
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Microsoft-koppeling stap mislukt', ['error' => $e === null ? null : $e::class]);
        MicrosoftFlow::fail('unexpected');
    }
}
