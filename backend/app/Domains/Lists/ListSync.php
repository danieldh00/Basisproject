<?php

namespace App\Domains\Lists;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The offline write queue's endpoint (ADR 0073, deviation from ADR 0053): a batch of mutations is applied in order, each
 * once. The mutation id is the key in `list_mutations`; a repeat (a phone that never saw the answer) gets the stored
 * result and changes nothing. Each mutation runs in its own transaction so one bad one cannot undo the rest.
 * One the database refuses for its content is dropped, because the phone would send it for ever and hold up the rest.
 */
final class ListSync
{
    public function __construct(private readonly ListWriter $writer, private readonly ListNotifier $notifier) {}

    /**
     * @param  list<array<string, mixed>>  $mutations
     * @return list<array{id: string, status: string, reason?: string}>
     */
    public function apply(User $user, array $mutations): array
    {
        $results = [];
        foreach ($mutations as $mutation) {
            $id = is_string($mutation['id'] ?? null) ? $mutation['id'] : '';
            $stored = DB::table('list_mutations')->where('id', $id)->where('user_id', $user->id)->value('result');
            if (is_string($stored)) {
                /** @var array{status: string, reason?: string} $result */
                $result = json_decode($stored, true);
                $results[] = ['id' => $id] + $result;

                continue;
            }
            $results[] = ['id' => $id] + $this->applyOne($user, $mutation, $id);
        }
        $this->notifier->notify($user, $this->writer->changes());

        return $results;
    }

    /**
     * @param  array<string, mixed>  $mutation
     * @return array{status: string, reason?: string}
     */
    private function applyOne(User $user, array $mutation, string $id): array
    {
        try {
            return $this->store($user, $id, fn (): array => $this->writer->apply($user, $mutation));
        } catch (QueryException $e) {
            if (! self::refusesContent($e)) {
                throw $e;
            }
        }
        try {
            // The same change sent twice at once meets itself on a unique key; the second time it finds it done.
            return $this->store($user, $id, fn (): array => $this->writer->apply($user, $mutation));
        } catch (QueryException $e) {
            if (! self::refusesContent($e)) {
                throw $e;
            }
            Log::warning('Wijziging op een lijstje geweigerd door de database', ['type' => $mutation['type'] ?? null, 'sqlstate' => $e->getCode()]);

            return $this->store($user, $id, fn (): array => ['status' => 'dropped', 'reason' => 'invalid']);
        }
    }

    /**
     * Applies and remembers the answer in one transaction.
     *
     * @param  callable(): array{status: string, reason?: string}  $apply
     * @return array{status: string, reason?: string}
     */
    private function store(User $user, string $id, callable $apply): array
    {
        return DB::transaction(function () use ($user, $id, $apply): array {
            $result = $apply();
            DB::table('list_mutations')->insertOrIgnore(['id' => $id, 'user_id' => $user->id, 'result' => json_encode($result), 'created_at' => now()]);

            return $result;
        });
    }

    /** SQLSTATE class 22 (data) or 23 (constraint). Anything else, such as a database that is away, may work later. */
    private static function refusesContent(QueryException $e): bool
    {
        return in_array(substr((string) $e->getCode(), 0, 2), ['22', '23'], true);
    }
}
