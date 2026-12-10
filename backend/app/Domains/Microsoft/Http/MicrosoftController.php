<?php

namespace App\Domains\Microsoft\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Microsoft\MicrosoftFlow;
use App\Domains\Microsoft\Setup\StartMicrosoftLoginJob;
use App\Domains\Microsoft\Setup\VerifyMicrosoftConnectionJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The Microsoft 365 koppeling (ADR 0045): status, connect (sign-in code, then the queue makes the app, the shared
 * mailbox and its scope), retry the mailbox step, check the scope again and disconnect. Everything that talks to
 * Microsoft runs in the queue; these actions check, store and queue.
 */
final class MicrosoftController
{
    public function show(): JsonResponse
    {
        return new JsonResponse(['data' => MicrosoftStatus::current()]);
    }

    /** Starts the setup: the queue asks Microsoft for a code the owner types on the Microsoft sign-in page. */
    public function connect(ConnectMicrosoftRequest $request, AuditLog $audit): JsonResponse
    {
        $this->refuseWhen(MicrosoftConnection::query()->exists(), 'microsoft.exists');
        $this->refuseWhenBusy();
        $mailbox = $request->string('mailbox')->toString();
        MicrosoftFlow::start(MicrosoftFlow::GRAPH_LOGIN, ['mailbox' => $mailbox]);
        StartMicrosoftLoginJob::dispatch(MicrosoftFlow::GRAPH_LOGIN, $mailbox, self::userId($request));
        $audit->record('microsoft.connect_started', self::userId($request), ['mailbox' => $mailbox]);

        return new JsonResponse(['data' => MicrosoftStatus::current()], 202);
    }

    /** After a failed or interrupted mailbox step: sign in again as Exchange admin and run the step again. */
    public function mailbox(Request $request): JsonResponse
    {
        $connection = MicrosoftConnection::query()->select(['id', 'mailbox', 'stage'])->first();
        $this->refuseWhen($connection === null, 'microsoft.missing');
        $this->refuseWhenBusy();
        /** @var MicrosoftConnection $connection */
        MicrosoftFlow::start(MicrosoftFlow::EXCHANGE_LOGIN, ['mailbox' => $connection->mailbox]);
        StartMicrosoftLoginJob::dispatch(MicrosoftFlow::EXCHANGE_LOGIN, $connection->mailbox, self::userId($request));

        return new JsonResponse(['data' => MicrosoftStatus::current()], 202);
    }

    /** Checks the scope again (Exchange can need a while to apply the role assignments). */
    public function verify(Request $request): JsonResponse
    {
        $connection = MicrosoftConnection::query()->select(['id', 'stage'])->first();
        $this->refuseWhen($connection === null, 'microsoft.missing');
        $this->refuseWhen($connection?->stage === MicrosoftConnection::STAGE_GRAPH, 'microsoft.wrong_stage');
        $this->refuseWhenBusy();
        MicrosoftFlow::busy(MicrosoftFlow::VERIFYING);
        VerifyMicrosoftConnectionJob::dispatch(self::userId($request));

        return new JsonResponse(['data' => MicrosoftStatus::current()], 202);
    }

    /**
     * Forgets the stored secret: mail falls back to the environment (or stops). The Entra app and the mailbox stay;
     * the screen links to the app so the owner can remove it, which also kills the secret on Microsoft's side.
     */
    public function destroy(Request $request, AuditLog $audit): JsonResponse
    {
        $connection = MicrosoftConnection::query()->select(['id', 'mailbox'])->first();
        if ($connection !== null) {
            $connection->delete();
            $audit->record('microsoft.disconnected', self::userId($request), ['mailbox' => $connection->mailbox]);
        }
        MicrosoftFlow::done();

        return new JsonResponse(['data' => MicrosoftStatus::current()]);
    }

    private function refuseWhenBusy(): void
    {
        $step = MicrosoftFlow::current()['step'];
        $this->refuseWhen($step !== null, 'microsoft.busy');
    }

    private function refuseWhen(bool $condition, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages(['connection' => __($message)]);
        }
    }

    private static function userId(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}
