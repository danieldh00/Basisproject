<?php

namespace App\Domains\Microsoft\Setup;

use App\Domains\Microsoft\MicrosoftFlow;
use App\Domains\Microsoft\MicrosoftSetupFailed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks Microsoft for a sign-in code (ADR 0045) for the Graph step or the Exchange step and starts polling for the
 * admin's sign-in. In the queue: the only container with egress.
 */
final class StartMicrosoftLoginJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * @param  string  $step  MicrosoftFlow::GRAPH_LOGIN or MicrosoftFlow::EXCHANGE_LOGIN
     */
    public function __construct(public readonly string $step, public readonly string $mailbox, public readonly ?string $userId = null) {}

    public function handle(DeviceLogin $login): void
    {
        $graph = $this->step === MicrosoftFlow::GRAPH_LOGIN;
        try {
            $code = $login->start($graph ? DeviceLogin::GRAPH_CLIENT : DeviceLogin::EXCHANGE_CLIENT, $graph ? DeviceLogin::GRAPH_SCOPE : DeviceLogin::EXCHANGE_SCOPE);
        } catch (MicrosoftSetupFailed $e) {
            MicrosoftFlow::fail($e->reason, $e->detail);

            return;
        }
        MicrosoftFlow::start($this->step, ['mailbox' => $this->mailbox], $code);
        PollMicrosoftLoginJob::dispatch($this->userId)->delay(now()->addSeconds($code['interval']));
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Microsoft-inlog starten mislukt', ['error' => $e === null ? null : $e::class]);
        MicrosoftFlow::fail('unexpected');
    }
}
