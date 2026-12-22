<?php

namespace App\Domains\Lists;

use App\Domains\Push\PushNotifier;
use App\Domains\Push\PushTopic;
use App\Models\User;

/**
 * Push for what changed on a list (ADR 0073): to the owner and the people it is shared with, never to the person who
 * made the change, and only to who switched list notifications on (off by default, ADR 0079). One notification per list: the tag replaces an earlier one, so a shopping trip with ten ticks is one
 * message on the phone that ends with the final count.
 */
final class ListNotifier
{
    public function __construct(private readonly ListAccess $access, private readonly PushNotifier $push) {}

    /** @param array<string, array{added: int, completed: int, reopened: int, removed: int, edited: int}> $changes */
    public function notify(User $actor, array $changes): void
    {
        foreach ($changes as $listId => $counts) {
            $list = TodoList::query()->select(['id', 'owner_id', 'name'])->find($listId);
            $body = $this->body($counts);
            if ($list === null || $body === '') {
                continue;
            }
            $others = User::query()->select(['id', 'role', 'blocked_at'])->whereIn('id', $this->access->peopleOf($list->id, $list->owner_id))->whereKeyNot($actor->id)->get();
            foreach ($others as $user) {
                $this->push->notify($user, PushTopic::Lists, $list->name, $body, '/lijstjes/'.$list->id, 'list-'.$list->id);
            }
        }
    }

    /** @param array{added: int, completed: int, reopened: int, removed: int, edited: int} $counts */
    public function body(array $counts): string
    {
        $labels = ['added' => 'toegevoegd', 'completed' => 'afgevinkt', 'reopened' => 'heropend', 'removed' => 'verwijderd', 'edited' => 'gewijzigd'];
        $parts = [];
        foreach ($labels as $key => $label) {
            if ($counts[$key] > 0) {
                $parts[] = $counts[$key].' '.$label;
            }
        }

        return implode(', ', $parts);
    }
}
