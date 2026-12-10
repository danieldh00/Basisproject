<?php

namespace App\Domains\Microsoft;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The Entra app the dashboard created for itself (ADR 0045), at most one, with the shared mailbox it works in. The
 * client secret is encrypted with APP_KEY and only decrypted when an app token is fetched. The app has no Graph
 * permissions of its own: what it may do comes from Exchange role assignments scoped to the one mailbox, and
 * `stage = verified` means a probe proved that scope (the mailbox is reachable, another mailbox is not).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $client_id
 * @property string $app_object_id
 * @property string $service_principal_id
 * @property string $client_secret
 * @property CarbonImmutable|null $secret_expires_at
 * @property string $mailbox
 * @property string $admin_address
 * @property string $stage
 * @property string|null $error
 * @property string|null $error_detail
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $last_polled_at
 * @property CarbonImmutable $created_at
 */
final class MicrosoftConnection extends Model
{
    use HasUuids;

    public const string STAGE_GRAPH = 'graph';

    public const string STAGE_MAILBOX = 'mailbox';

    public const string STAGE_VERIFIED = 'verified';

    /** Everything the status screen needs; never the secret. */
    public const array STATUS_COLUMNS = ['id', 'tenant_id', 'client_id', 'mailbox', 'stage', 'error', 'error_detail', 'secret_expires_at', 'verified_at', 'last_polled_at', 'created_at'];

    /** @var list<string> */
    protected $fillable = ['tenant_id', 'client_id', 'app_object_id', 'service_principal_id', 'client_secret', 'secret_expires_at', 'mailbox', 'admin_address', 'stage'];

    /** @var list<string> */
    protected $hidden = ['client_secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
            'secret_expires_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'last_polled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** The mailbox mails are sent from and read in: only once the scope is proven, otherwise the env fallback applies. */
    public static function verifiedMailbox(): ?string
    {
        $mailbox = self::query()->where('stage', self::STAGE_VERIFIED)->value('mailbox');

        return is_string($mailbox) ? $mailbox : null;
    }

    /**
     * App credentials for Graph: the verified connection, otherwise the GRAPH_* environment (ADR 0012).
     *
     * @return array{tenant: string, client: string, secret: string}
     */
    public static function credentials(): array
    {
        $connection = self::query()->where('stage', self::STAGE_VERIFIED)
            ->select(['tenant_id', 'client_id', 'client_secret'])->first();
        if ($connection !== null) {
            return ['tenant' => $connection->tenant_id, 'client' => $connection->client_id, 'secret' => $connection->client_secret];
        }

        return [
            'tenant' => config()->string('services.microsoft_graph.tenant_id'),
            'client' => config()->string('services.microsoft_graph.client_id'),
            'secret' => config()->string('services.microsoft_graph.client_secret'),
        ];
    }
}
