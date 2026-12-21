<?php

namespace App\Domains\Lists;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The offline write queue's endpoint (ADR 0073, deviation from ADR 0053): a batch of mutations is applied in order, each
 * once. The mutation id is the key in `list_mutations`; a repeat (a phone that never saw the answer) gets the stored
 * result and changes nothing. Each mutation runs in its own transaction so one bad one cannot undo the rest.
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
            $result = DB::transaction(function () use ($user, $mutation, $id): array {
                $result = $this->writer->apply($user, $mutation);
                DB::table('list_mutations')->insertOrIgnore(['id' => $id, 'user_id' => $user->id, 'result' => json_encode($result), 'created_at' => now()]);

                return $result;
            });
            $results[] = ['id' => $id] + $result;
        }
        $this->notifier->notify($user, $this->writer->changes());

        return $results;
    }
}
