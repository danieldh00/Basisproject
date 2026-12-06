<?php

namespace App\Domains\ExternalSource\Http;

use App\Domains\ExternalSource\Changes\ChangeStatus;
use App\Domains\ExternalSource\ExternalChange;
use App\Domains\ExternalSource\ExternalCollection;
use App\Domains\ExternalSource\ExternalRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Search, filter, sort and page the mirror of one collection. Fields come from /meta, so any new field of a source
 * is searchable and sortable without code changes. Values are bound, field names checked against /meta.
 */
final class RecordQuery
{
    /**
     * @param  array<string, mixed>  $input  validated ListRecordsRequest input
     * @return array{records: Collection<int, ExternalRecord>, changes: Collection<string, ExternalChange>, total: int, page: int, per_page: int}
     */
    public static function run(ExternalCollection $collection, array $input): array
    {
        $fieldNames = $collection->fieldNames();
        $query = ExternalRecord::query()->select(ExternalRecord::COLUMNS)
            ->where('collection_id', $collection->id)
            ->where('deleted', ($input['deleted'] ?? '0') === '1');

        $search = is_string($input['q'] ?? null) ? trim($input['q']) : '';
        if ($search !== '') {
            $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
            $query->where(fn (Builder $q) => $q->whereRaw('exists (select 1 from jsonb_each_text(data) as field where lower(field.value) like ?)', [$like])->orWhereRaw('lower(remote_id) like ?', [$like]));
        }

        $filters = is_array($input['filter'] ?? null) ? $input['filter'] : [];
        foreach ($filters as $field => $value) {
            if (! in_array($field, $fieldNames, true)) {
                throw ValidationException::withMessages(['filter' => __('external_sources.unknown_field', ['field' => (string) $field])]);
            }
            $query->whereRaw('data->>(?::text) = ?', [$field, is_scalar($value) ? (string) $value : '']);
        }

        $sort = is_string($input['sort'] ?? null) ? $input['sort'] : '_version';
        $direction = ($input['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        if ($sort === '_id') {
            // Stable order for paging through everything (the export): a changed record never moves between pages.
            $query->orderBy('remote_id', $direction);
        } elseif ($sort === '_version') {
            $query->orderBy('remote_version', $direction);
        } elseif (in_array($sort, $fieldNames, true)) {
            // jsonb ordering: numbers as numbers, text as text; nulls last either way.
            $query->orderByRaw('data->(?::text) '.$direction.' nulls last', [$sort]);
        } else {
            throw ValidationException::withMessages(['sort' => __('external_sources.unknown_field', ['field' => $sort])]);
        }
        $query->orderBy('remote_id');

        $perPage = is_numeric($input['per_page'] ?? null) ? (int) $input['per_page'] : 25;
        $page = is_numeric($input['page'] ?? null) ? (int) $input['page'] : 1;
        $total = (clone $query)->count();
        $records = $query->forPage($page, $perPage)->get();

        return ['records' => $records, 'changes' => self::openChanges($collection, $records), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * The open change per record, for one page of records in one query.
     *
     * @param  Collection<int, ExternalRecord>  $records
     * @return Collection<string, ExternalChange>
     */
    public static function openChanges(ExternalCollection $collection, Collection $records): Collection
    {
        /** @var Collection<string, ExternalChange> $byRecord */
        $byRecord = new Collection;
        if ($records->isEmpty()) {
            return $byRecord;
        }

        $changes = ExternalChange::query()->select(ExternalChange::COLUMNS)
            ->where('collection_id', $collection->id)
            ->whereIn('remote_id', $records->pluck('remote_id')->all())
            ->whereIn('status', ChangeStatus::open())
            ->orderBy('created_at')
            ->get();
        foreach ($changes as $change) {
            $byRecord->put((string) $change->remote_id, $change);
        }

        return $byRecord;
    }
}
