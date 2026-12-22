<?php

namespace App\Domains\House;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One command on its way to Home Assistant (ADR 0081): waiting for the listener, sent, and then done once Home Assistant
 * reports the new state, or failed. A command that waited too long never runs any more.
 *
 * @property string $id
 * @property string $device
 * @property string $action
 * @property array<string, mixed> $content
 * @property string $status
 * @property string|null $error
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 */
final class HouseCommand extends Model
{
    use HasUuids;

    public const string WAITING = 'waiting';

    public const string SENT = 'sent';

    public const string DONE = 'done';

    public const string FAILED = 'failed';

    public const int EXPIRES_SECONDS = 10;

    /** How long the answers stay visible to the page. */
    private const int SHOWN_SECONDS = 60;

    /** @var list<string> */
    protected $fillable = ['device', 'action', 'content', 'status', 'error', 'sent_at'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['content' => 'encrypted:array', 'sent_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /**
     * @param  array{service: string, data: array<string, mixed>, expect: array<string, mixed>}  $plan
     */
    public static function queue(string $device, string $action, string $entity, array $plan): self
    {
        // The last wish counts: an older one for the same thing must not run after it, and one that was already sent can no
        // longer be judged by the state this one leads to. Switching off also overtakes a dimmer that is still waiting.
        self::query()->where('device', $device)->where(static function (Builder $older) use ($action): void {
            $older->where('status', self::SENT)->orWhere(static fn (Builder $waiting): Builder => $waiting->where('status', self::WAITING)->when($action !== 'power', static fn (Builder $same): Builder => $same->where('action', $action)));
        })->delete();
        self::query()->where('created_at', '<', now()->subDay())->delete();

        return self::query()->create(['device' => $device, 'action' => $action, 'content' => ['entity' => $entity, ...$plan], 'status' => self::WAITING]);
    }

    /**
     * @return Builder<self>
     */
    public static function due(): Builder
    {
        return self::query()->where('status', self::WAITING)->where('created_at', '>', now()->subSeconds(self::EXPIRES_SECONDS));
    }

    /**
     * @return list<array<string, string|null>> the commands of the last minute, for the page
     */
    public static function recent(): array
    {
        return array_values(self::query()->select(['id', 'device', 'action', 'status', 'error', 'created_at'])->where('created_at', '>', now()->subSeconds(self::SHOWN_SECONDS))->oldest('created_at')->get()
            ->map(static fn (self $command): array => $command->summary())->all());
    }

    /**
     * @return array{id: string, device: string, action: string, status: string, error: string|null}
     */
    public function summary(): array
    {
        $expired = $this->status === self::WAITING && $this->created_at->addSeconds(self::EXPIRES_SECONDS)->isPast();

        return ['id' => $this->id, 'device' => $this->device, 'action' => $this->action, 'status' => $expired ? self::FAILED : $this->status, 'error' => $expired ? 'expired' : $this->error];
    }
}
