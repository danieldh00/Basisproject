<?php

namespace App\Domains\Microsoft\Setup;

use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Microsoft\MicrosoftSetupFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Proves that the app can reach its shared mailbox and no other (ADR 0045). The app has no Graph permissions of its own,
 * so a mailbox it can read is one an Exchange role assignment allows. The positive probe (the shared mailbox answers)
 * may take a while right after the assignment (Exchange needs time to apply it): the caller retries. The negative probe
 * (the admin's own mailbox must be refused) is what makes the connection safe: when it answers, the scope is too wide
 * and the connection is never marked verified.
 */
final class ScopeVerifier
{
    /**
     * @throws MicrosoftSetupFailed `verify_pending` when the shared mailbox is not reachable yet, `scope_too_wide` when
     *                              another mailbox is, `unreachable` when Microsoft cannot be reached
     */
    public function verify(MicrosoftConnection $connection): void
    {
        $tokens = new GraphTokenProvider(static fn (): array => [
            'tenant' => $connection->tenant_id, 'client' => $connection->client_id, 'secret' => $connection->client_secret,
        ]);
        try {
            $token = $tokens->token();
        } catch (\RuntimeException $e) {
            // The secret was just made: Entra can need a minute before it accepts it.
            throw new MicrosoftSetupFailed('verify_pending', $e->getMessage());
        }
        $own = $this->probe($token, $connection->mailbox);
        if ($own !== 200) {
            throw new MicrosoftSetupFailed('verify_pending', 'Het gedeelde postvak antwoordde met HTTP '.$own.'.');
        }
        $other = $this->probe($token, $connection->admin_address);
        if ($other === 200) {
            throw new MicrosoftSetupFailed('scope_too_wide');
        }
    }

    private function probe(#[\SensitiveParameter] string $token, string $mailbox): int
    {
        try {
            return Http::withToken($token)->acceptJson()->timeout(20)
                ->get('https://graph.microsoft.com/v1.0/users/'.rawurlencode($mailbox).'/mailFolders/inbox/messages?$top=1&$select=id')
                ->status();
        } catch (ConnectionException) {
            throw new MicrosoftSetupFailed('unreachable');
        }
    }
}
