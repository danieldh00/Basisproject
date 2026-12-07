<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Changes\ChangeStatus;
use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalSource;
use App\Domains\ExternalSource\ExternalSourceCredential;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The API shape of sources: explicit fields, the active collections with record counts, and open changes per status.
 * Counts for any number of sources come from two grouped queries (no N+1).
 */
final class SourceResource
{
    /**
     * @param  Collection<int, ExternalSource>  $sources
     * @return list<array<string, mixed>>
     */
    public static function collection(Collection $sources): array
    {
        $ids = $sources->pluck('id')->all();
        $collections = ExternalCollection::query()->select(ExternalCollection::COLUMNS)
            ->whereIn('source_id', $ids)->whereNull('removed_at')->orderBy('label')->get()->groupBy('source_id');
        $counts = DB::table('external_records')->select('collection_id', DB::raw('count(*) as total'))
            ->whereIn('source_id', $ids)->where('deleted', false)->groupBy('collection_id')->pluck('total', 'collection_id');
        $changes = DB::table('external_changes')->select('source_id', 'status', DB::raw('count(*) as total'))
            ->whereIn('source_id', $ids)->whereIn('status', ChangeStatus::open())->groupBy('source_id', 'status')->get();
        $credentials = ExternalSourceCredential::query()->select(ExternalSourceCredential::STATUS_COLUMNS)
            ->whereIn('source_id', $ids)->get()->keyBy('source_id');

        return array_values($sources->map(function (ExternalSource $source) use ($collections, $counts, $changes, $credentials): array {
            $open = ['pending' => 0, 'conflict' => 0, 'failed' => 0];
            foreach ($changes->where('source_id', $source->id) as $row) {
                $status = is_string($row->status ?? null) ? $row->status : '';
                $open[$status] = is_numeric($row->total ?? null) ? (int) $row->total : 0;
            }
            /** @var Collection<int, ExternalCollection> $own */
            $own = $collections->get($source->id, collect());

            return [
                ...self::fields($source),
                'collections' => $own->map(fn (ExternalCollection $collection): array => CollectionResource::summary(
                    $collection, is_numeric($counts->get($collection->id)) ? (int) $counts->get($collection->id) : 0,
                ))->values()->all(),
                'open_changes' => $open,
                'credentials' => self::credentials($credentials->get($source->id)),
            ];
        })->all());
    }

    /**
     * @return array<string, mixed>
     */
    public static function make(ExternalSource $source): array
    {
        return self::collection(collect([$source]))[0];
    }

    /**
     * Whether a token is set in the app, its last four characters and when it was set. Never the secret itself;
     * the Access client id is encrypted too, so only its presence is read (raw, without decrypting).
     *
     * @return array{stored: bool, hint: string|null, access: bool, updated_at: string|null}
     */
    private static function credentials(?ExternalSourceCredential $credential): array
    {
        if ($credential === null) {
            return ['stored' => false, 'hint' => null, 'access' => false, 'updated_at' => null];
        }

        return [
            'stored' => true,
            'hint' => $credential->token_hint,
            'access' => $credential->getRawOriginal('access_client_id') !== null,
            'updated_at' => $credential->updated_at->utc()->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function fields(ExternalSource $source): array
    {
        return [
            'id' => $source->id,
            'name' => $source->name,
            'base_url' => $source->base_url,
            'secret_ref' => $source->secret_ref,
            'enabled' => $source->enabled,
            'contract_version' => $source->contract_version,
            'app_name' => $source->app_name,
            'app_version' => $source->app_version,
            'last_sync_at' => $source->last_sync_at?->utc()->toIso8601ZuluString(),
            'sync_attempted_at' => $source->sync_attempted_at?->utc()->toIso8601ZuluString(),
            'sync_error' => $source->sync_error?->value,
            'created_at' => $source->created_at->utc()->toIso8601ZuluString(),
            'updated_at' => $source->updated_at->utc()->toIso8601ZuluString(),
        ];
    }
}
