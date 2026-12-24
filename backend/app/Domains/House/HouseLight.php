<?php

namespace App\Domains\House;

use App\Domains\Audit\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * The light of a lifelike room, computed on this server after the room itself is already shown (ADR 0103). The app and the
 * container `light` share one folder: a package comes in as `<room>/<revision>/part-000` and further, `job.json` says that
 * it is whole, the container writes `status.json` and `out/`, and this class places the result as the new room.
 *
 * @phpstan-type LightJob array{room: string, state: 'queued'|'running'|'placed'|'outdated'|'failed', progress: float, seconds_left: int|null, stalled: bool, started_at: string|null, finished_at: string|null}
 */
final class HouseLight
{
    /** The version of the package that the container reads; its image has the tag `light-<FORMAT>`. */
    public const int FORMAT = 1;

    public const int MAX_PARTS = 30;

    /** The container reports every few seconds; after this long without a word something is wrong. */
    private const int STALLED_SECONDS = 600;

    private const int KEEP_RESULT_DAYS = 7;

    private const int KEEP_UNFINISHED_DAYS = 1;

    public function __construct(private readonly HouseRoom $rooms, private readonly AuditLog $audit) {}

    public static function available(): bool
    {
        return self::root() !== '' && File::isDirectory(self::root());
    }

    /**
     * Keeps one part of a package. With the last one the work can begin, and an older package of the same room goes.
     *
     * @param  string  $base  the revision of the room that this light is for
     */
    public function keep(string $room, int $level, string $revision, string $base, int $parts, int $part, string $bytes, ?string $ownerId): bool
    {
        $folder = self::root()."/{$room}/{$revision}";
        if (File::exists("{$folder}/status.json")) {
            File::deleteDirectory($folder);
        }
        File::ensureDirectoryExists($folder, 0750);
        self::write($folder.sprintf('/part-%03d', $part), $bytes);
        if (count(File::glob("{$folder}/part-???")) < $parts) {
            return false;
        }
        foreach (self::folders($room) as $other) {
            if ($other !== $folder) {
                self::discard($other);
            }
        }
        self::write("{$folder}/job.json", json_encode(['parts' => $parts, 'level' => $level, 'base' => $base, 'owner' => $ownerId, 'queued_at' => now()->getTimestamp()], JSON_THROW_ON_ERROR));

        return true;
    }

    /**
     * What is waiting, being computed or finished lately, one line per room.
     *
     * @return list<LightJob>
     */
    public function all(): array
    {
        $jobs = [];
        foreach (self::folders() as $folder) {
            $job = self::read("{$folder}/job.json");
            $status = self::read("{$folder}/status.json");
            $state = self::text($status, 'state');
            if ($job === null && ! in_array($state, ['placed', 'outdated', 'failed'], true)) {
                continue;
            }
            $heard = self::number($status, 'updated_at') ?? self::number($job, 'queued_at') ?? 0;
            $progress = $status['progress'] ?? 0;
            $jobs[] = [
                'room' => basename(dirname($folder)),
                'state' => match ($state) {
                    'placed', 'outdated', 'failed' => $state,
                    // Finished, but not placed yet: that takes a minute at most.
                    'running', 'done' => 'running',
                    default => 'queued',
                },
                'progress' => is_numeric($progress) ? round(max(0, min(1, (float) $progress)), 3) : 0.0,
                'seconds_left' => self::number($status, 'left'),
                'stalled' => $job !== null && now()->getTimestamp() - $heard > self::STALLED_SECONDS,
                'started_at' => self::moment($status, 'started_at'),
                'finished_at' => self::moment($status, 'finished_at'),
            ];
        }
        // A room that waits for another one has no news of its own, but nothing is wrong with it.
        $busy = array_filter($jobs, static fn (array $job): bool => $job['state'] === 'running' && ! $job['stalled']) !== [];

        return array_map(static fn (array $job): array => $busy && $job['state'] === 'queued' ? [...$job, 'stalled' => false] : $job, $jobs);
    }

    /** Places what is finished and clears away what nobody needs any more. */
    public function settle(): void
    {
        foreach (self::folders() as $folder) {
            $job = self::read("{$folder}/job.json");
            $status = self::read("{$folder}/status.json");
            if ($job !== null && self::text($status, 'state') === 'done') {
                $this->finish($folder, $status ?? [], $this->place($folder, $job));
            } elseif ($job !== null && self::text($status, 'state') === 'failed') {
                $this->finish($folder, $status ?? [], 'failed');
            } elseif ($job === null) {
                $days = self::moment($status, 'finished_at') === null ? self::KEEP_UNFINISHED_DAYS : self::KEEP_RESULT_DAYS;
                if (File::lastModified($folder) < now()->subDays($days)->getTimestamp()) {
                    self::discard($folder);
                }
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $job
     * @return 'placed'|'outdated'|'failed'
     */
    private function place(string $folder, array $job): string
    {
        $room = basename(dirname($folder));
        $files = [];
        foreach (HouseRoom::PARTS as $part) {
            $path = "{$folder}/out/{$part}.bin";
            $bytes = File::isFile($path) && File::size($path) <= HouseRoom::MAX_KILOBYTES * 1024 ? File::get($path) : '';
            if (! str_starts_with($bytes, HouseRoom::MARK)) {
                return 'failed';
            }
            $files[$part] = $bytes;
        }
        $revision = hash('sha256', implode('', $files));
        $shown = $this->rooms->revision($room);
        if ($shown === $revision) {
            return 'placed';
        }
        // Somebody placed another version of this room in the meantime: this light belongs to furniture that is gone.
        if ($shown === null || $shown !== self::text($job, 'base')) {
            return 'outdated';
        }
        foreach ($files as $part => $bytes) {
            $this->rooms->keep($room, self::number($job, 'level') ?? 0, $revision, $part, $bytes);
        }
        $this->audit->record('house.room_saved', self::text($job, 'owner'), ['via' => 'light', 'room' => $room]);

        return 'placed';
    }

    /** @param array<array-key, mixed> $status */
    private function finish(string $folder, array $status, string $state): void
    {
        self::write("{$folder}/status.json", json_encode([...$status, 'state' => $state, 'left' => null, 'finished_at' => now()->getTimestamp()], JSON_THROW_ON_ERROR));
        File::deleteDirectory("{$folder}/out");
        File::deleteDirectory("{$folder}/done");
        foreach (File::files($folder) as $file) {
            if ($file->getFilename() !== 'status.json') {
                File::delete($file->getPathname());
            }
        }
    }

    /** Without `job.json` the container stops the work on it, so that goes first. */
    private static function discard(string $folder): void
    {
        File::delete("{$folder}/job.json");
        File::deleteDirectory($folder);
    }

    /** In one go, so the container never reads half a file. */
    private static function write(string $path, string $content): void
    {
        if (File::put("{$path}.new", $content) === false || ! File::move("{$path}.new", $path)) {
            throw new RuntimeException('The folder for the light of the house cannot be written.');
        }
    }

    /** @return list<string> */
    private static function folders(string $room = '*'): array
    {
        return self::available() ? array_values(array_filter(File::glob(self::root()."/{$room}/*", GLOB_ONLYDIR), is_string(...))) : [];
    }

    /** @return array<array-key, mixed>|null */
    private static function read(string $path): ?array
    {
        $content = File::isFile($path) ? json_decode(File::get($path), true) : null;

        return is_array($content) ? $content : null;
    }

    /** @param array<array-key, mixed>|null $from */
    private static function text(?array $from, string $key): ?string
    {
        return is_string($from[$key] ?? null) ? $from[$key] : null;
    }

    /** @param array<array-key, mixed>|null $from */
    private static function number(?array $from, string $key): ?int
    {
        return is_int($from[$key] ?? null) ? $from[$key] : null;
    }

    /** @param array<array-key, mixed>|null $from */
    private static function moment(?array $from, string $key): ?string
    {
        $at = self::number($from, $key);

        return $at === null ? null : Carbon::createFromTimestampUTC($at)->toIso8601ZuluString();
    }

    private static function root(): string
    {
        $folder = config('house.light_dir');

        return is_string($folder) ? $folder : '';
    }
}
