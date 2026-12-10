<?php

namespace App\Domains\Microsoft\Setup;

use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Microsoft\MicrosoftSetupFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * First half of the setup (ADR 0045), as the signed-in admin: makes the Entra app "Dashboard mail", its identity and a
 * client secret. The app gets no Graph permissions at all: what it may do is given by Exchange, per mailbox
 * (ExchangeProvisioner). An app with the same name that the dashboard did not make (no tag) is never touched.
 */
final class GraphProvisioner
{
    public const string APP_NAME = 'Dashboard mail';

    public const string APP_TAG = 'dashboard-mail';

    private const string GRAPH = 'https://graph.microsoft.com/v1.0';

    private const int SECRET_MONTHS = 24;

    public function provision(#[\SensitiveParameter] string $token, string $mailbox): MicrosoftConnection
    {
        $organization = $this->get($token, '/organization?$select=id');
        $tenantId = data_get($organization, 'value.0.id');
        if (! is_string($tenantId) || preg_match('/^[0-9a-f-]{36}$/i', $tenantId) !== 1) {
            throw new MicrosoftSetupFailed('graph_failed', 'De organisatie is niet opgevraagd.');
        }
        $me = $this->get($token, '/me?$select=userPrincipalName');
        $adminAddress = is_string($me['userPrincipalName'] ?? null) ? strtolower($me['userPrincipalName']) : null;
        if ($adminAddress === null) {
            throw new MicrosoftSetupFailed('graph_failed', 'Het adres van de beheerder is niet opgevraagd.');
        }

        $found = $this->get($token, '/applications?$filter='.rawurlencode("displayName eq '".self::APP_NAME."'").'&$select=id,appId,tags');
        /** @var list<array<string, mixed>> $apps */
        $apps = is_array($found['value'] ?? null) ? array_values($found['value']) : [];
        if (count($apps) > 1 || (count($apps) === 1 && ! in_array(self::APP_TAG, is_array($apps[0]['tags'] ?? null) ? $apps[0]['tags'] : [], true))) {
            throw new MicrosoftSetupFailed('name_taken');
        }
        $application = $apps[0] ?? $this->send($token, 'POST', '/applications', [
            'displayName' => self::APP_NAME, 'signInAudience' => 'AzureADMyOrg', 'tags' => [self::APP_TAG],
        ]);
        $objectId = $application['id'] ?? null;
        $clientId = $application['appId'] ?? null;
        if (! is_string($objectId) || ! is_string($clientId)) {
            throw new MicrosoftSetupFailed('graph_failed', 'De app is niet aangemaakt.');
        }

        $principals = $this->get($token, '/servicePrincipals?$filter='.rawurlencode("appId eq '{$clientId}'").'&$select=id');
        $principalId = data_get($principals, 'value.0.id')
            ?? ($this->send($token, 'POST', '/servicePrincipals', ['appId' => $clientId])['id'] ?? null);
        if (! is_string($principalId)) {
            throw new MicrosoftSetupFailed('graph_failed', 'De identiteit van de app is niet aangemaakt.');
        }

        $end = now()->addMonths(self::SECRET_MONTHS);
        $password = $this->send($token, 'POST', "/applications/{$objectId}/addPassword", [
            'passwordCredential' => ['displayName' => 'Dashboard '.now()->format('Y-m-d'), 'endDateTime' => $end->utc()->toIso8601ZuluString()],
        ]);
        $secret = $password['secretText'] ?? null;
        if (! is_string($secret) || $secret === '') {
            throw new MicrosoftSetupFailed('graph_failed', 'Het clientgeheim is niet teruggegeven.');
        }

        MicrosoftConnection::query()->delete();

        return MicrosoftConnection::query()->create([
            'tenant_id' => $tenantId, 'client_id' => $clientId, 'app_object_id' => $objectId, 'service_principal_id' => $principalId,
            'client_secret' => $secret, 'secret_expires_at' => $end, 'mailbox' => $mailbox, 'admin_address' => $adminAddress,
            'stage' => MicrosoftConnection::STAGE_GRAPH,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function get(#[\SensitiveParameter] string $token, string $path): array
    {
        return $this->send($token, 'GET', $path, null);
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function send(#[\SensitiveParameter] string $token, string $method, string $path, ?array $body): array
    {
        try {
            $request = Http::withToken($token)->acceptJson()->timeout(20);
            $response = $method === 'GET' ? $request->get(self::GRAPH.$path) : $request->post(self::GRAPH.$path, $body ?? []);
        } catch (ConnectionException) {
            throw new MicrosoftSetupFailed('unreachable');
        }
        if (! $response->successful()) {
            throw $this->failure($response);
        }
        $json = $response->json();

        /** @var array<string, mixed> $result */
        $result = is_array($json) ? $json : [];

        return $result;
    }

    private function failure(Response $response): MicrosoftSetupFailed
    {
        $reason = in_array($response->status(), [401, 403], true) ? 'not_admin' : 'graph_failed';

        return new MicrosoftSetupFailed($reason, DeviceLogin::errorOf($response->json()) ?? 'HTTP '.$response->status());
    }
}
