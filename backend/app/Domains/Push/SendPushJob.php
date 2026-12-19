<?php

namespace App\Domains\Push;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Pushes one message to every subscription of a user (ADR 0053). A subscription the push service reports as gone
 * (404/410) is removed. A temporary failure on any of them makes the job retry; subscriptions that already got the
 * message would get it twice, so the message carries a `tag`: the phone replaces a notification with the same tag.
 */
final class SendPushJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    /**
     * @param  array{title: string, body: string, url: string, tag: string}  $message
     */
    public function __construct(public readonly string $userId, public readonly array $message) {}

    public function handle(PushSender $sender): void
    {
        $retry = false;
        foreach (PushSubscription::query()->select(PushSubscription::COLUMNS)->where('user_id', $this->userId)->get() as $subscription) {
            $result = $sender->send($subscription, $this->message);
            if ($result === false) {
                $subscription->delete();
            } elseif ($result === null) {
                $retry = true;
            }
        }
        if ($retry) {
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);
        }
    }
}
