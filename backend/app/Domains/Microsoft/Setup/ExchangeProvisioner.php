<?php

namespace App\Domains\Microsoft\Setup;

use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Microsoft\MicrosoftSetupFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Second half of the setup (ADR 0045), as the signed-in Exchange admin, through the Exchange Online admin API (the same
 * REST endpoint the Exchange PowerShell module uses; Graph cannot create a shared mailbox). It makes the shared mailbox
 * when it does not exist yet, registers the app in Exchange and gives it exactly two roles ("Application Mail.Send" and
 * "Application Mail.ReadWrite", RBAC for Applications), both scoped to that one mailbox. Every step may run twice.
 */
final class ExchangeProvisioner
{
    public const string SCOPE_NAME = 'Dashboard mailbox';

    private const array ROLES = ['Application Mail.Send', 'Application Mail.ReadWrite'];

    public function provision(#[\SensitiveParameter] string $token, MicrosoftConnection $connection): void
    {
        $mailbox = $connection->mailbox;
        $alias = strstr($mailbox, '@', true);
        if (! self::validMailbox($mailbox) || $alias === false) {
            throw new MicrosoftSetupFailed('exchange_failed', 'Ongeldig postvakadres.');
        }

        try {
            $this->invoke($token, $connection, 'Get-Mailbox', ['Identity' => $mailbox]);
        } catch (MicrosoftSetupFailed) {
            // Not there (or not readable): make it. A real problem shows in the answer to this call.
            $this->invoke($token, $connection, 'New-Mailbox', ['Shared' => true, 'Name' => $alias, 'DisplayName' => 'Dashboard', 'Alias' => $alias, 'PrimarySmtpAddress' => $mailbox]);
        }
        $this->tolerateExisting(fn () => $this->invoke($token, $connection, 'New-ServicePrincipal', ['AppId' => $connection->client_id, 'ObjectId' => $connection->service_principal_id, 'DisplayName' => GraphProvisioner::APP_NAME]));
        $this->tolerateExisting(fn () => $this->invoke($token, $connection, 'New-ManagementScope', ['Name' => self::SCOPE_NAME, 'RecipientRestrictionFilter' => "PrimarySmtpAddress -eq '{$mailbox}'"]));
        // An earlier connection may have left the scope behind for another mailbox: always point it at this one.
        $this->invoke($token, $connection, 'Set-ManagementScope', ['Identity' => self::SCOPE_NAME, 'RecipientRestrictionFilter' => "PrimarySmtpAddress -eq '{$mailbox}'"]);
        foreach (self::ROLES as $role) {
            $this->tolerateExisting(fn () => $this->invoke($token, $connection, 'New-ManagementRoleAssignment', ['App' => $connection->client_id, 'Role' => $role, 'CustomResourceScope' => self::SCOPE_NAME]));
        }
    }

    /** Only a plain address: it ends up inside a filter expression. */
    public static function validMailbox(string $mailbox): bool
    {
        return strlen($mailbox) <= 254 && preg_match('/^[a-z0-9][a-z0-9._-]*@[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i', $mailbox) === 1;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function invoke(#[\SensitiveParameter] string $token, MicrosoftConnection $connection, string $cmdlet, array $parameters): array
    {
        $domain = substr(strrchr($connection->admin_address, '@') ?: '@', 1);
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(60)
                ->withHeaders(['X-AnchorMailbox' => 'UPN:SystemMailbox{bb558c35-97f1-4cb9-8ff7-d53741dc928c}@'.$domain])
                ->post('https://outlook.office365.com/adminapi/beta/'.rawurlencode($connection->tenant_id).'/InvokeCommand', [
                    'CmdletInput' => ['CmdletName' => $cmdlet, 'Parameters' => $parameters],
                ]);
        } catch (ConnectionException) {
            throw new MicrosoftSetupFailed('unreachable');
        }
        if (! $response->successful()) {
            $reason = in_array($response->status(), [401, 403], true) ? 'exchange_denied' : 'exchange_failed';

            throw new MicrosoftSetupFailed($reason, $cmdlet.': '.(self::exchangeError($response->json()) ?? DeviceLogin::errorOf($response->json()) ?? 'HTTP '.$response->status()));
        }
        $json = $response->json();

        /** @var array<string, mixed> $result */
        $result = is_array($json) ? $json : [];

        return $result;
    }

    /**
     * The readable cause of an Exchange admin API error. The top-level message is only "Error executing cmdlet": the
     * real reason sits in error.details[].message or the inner error. Only the first line of each message is used.
     */
    public static function exchangeError(mixed $body): ?string
    {
        $error = is_array($body) ? ($body['error'] ?? null) : null;
        if (! is_array($error)) {
            return null;
        }
        $messages = [];
        $details = $error['details'] ?? null;
        foreach (is_array($details) ? $details : [] as $detail) {
            $messages[] = is_array($detail) ? ($detail['message'] ?? null) : null;
        }
        $inner = $error['innererror'] ?? ($error['innerError'] ?? null);
        $messages[] = is_array($inner) ? ($inner['message'] ?? null) : null;
        $texts = [];
        foreach ($messages as $message) {
            $line = is_string($message) ? trim((string) strtok($message, "\r\n")) : '';
            if ($line !== '' && ! in_array($line, $texts, true)) {
                $texts[] = $line;
            }
        }
        if ($texts === []) {
            return null;
        }
        $text = implode(' | ', $texts);
        if (preg_match('/Enable-OrganizationCustomization|organization.{0,20}customiz|dehydrat/i', $text) === 1) {
            $text = 'Voer in Exchange Online PowerShell eenmalig Enable-OrganizationCustomization uit en probeer opnieuw. '.$text;
        }

        return mb_substr($text, 0, 300);
    }

    /** A second run finds what the first made: that is fine. Everything else is an error. */
    private function tolerateExisting(callable $step): void
    {
        try {
            $step();
        } catch (MicrosoftSetupFailed $e) {
            if ($e->reason === 'exchange_failed' && preg_match('/already|bestaat al|AlreadyExist/i', (string) $e->detail) === 1) {
                return;
            }
            throw $e;
        }
    }
}
