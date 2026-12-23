<?php

namespace App\Domains\House;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The lifelike rooms of the 3D house (ADR 0092, ADR 0095). A room comes in parts, because together they are larger than one
 * upload may be; the page gets a room only once all its parts are there, and until then keeps the one before.
 *
 * @phpstan-type StoredRoom array{room: string, level: int, revision: string, bytes: array<string, int>, uploaded_at: string|null}
 */
final class HouseRoom
{
    /** What every screen needs, and the pictures for a small or a large one. */
    public const array PARTS = ['shared', 'phone', 'desktop'];

    /** The first bytes of every part. */
    public const string MARK = 'KAMER001';

    public const int MAX_KILOBYTES = 7168;

    /** How a room is named in the address and in the database. */
    public const string NAME = '/\A[a-z0-9]([a-z0-9-]{0,38}[a-z0-9])?\z/';

    /** As many levels as the page draws. */
    public const int MAX_LEVEL = 5;

    /**
     * The rooms that are whole, by level and name.
     *
     * @return list<StoredRoom>
     */
    public function all(): array
    {
        $rows = HouseRoomFile::query()->select(['room', 'level', 'revision', 'part', 'bytes', 'created_at'])->orderBy('level')->orderBy('room')->orderByDesc('created_at')->get();

        return array_values($rows->groupBy('room')->map(static fn (Collection $files): ?array => self::whole($files))->filter()->all());
    }

    public function revision(string $room): ?string
    {
        $files = HouseRoomFile::query()->select(['room', 'level', 'revision', 'part', 'bytes', 'created_at'])->where('room', $room)->orderByDesc('created_at')->get();

        return self::whole($files)['revision'] ?? null;
    }

    public function read(string $revision, string $part): ?string
    {
        $content = HouseRoomFile::query()->select(['id', 'content'])->where('revision', $revision)->where('part', $part)->first()?->content;

        return $content === null ? null : (base64_decode($content, true) ?: null);
    }

    /** Keeps one part. The last one of a file makes that file the room, and only then its older ones go. */
    public function keep(string $room, int $level, string $revision, string $part, string $bytes): void
    {
        DB::transaction(function () use ($room, $level, $revision, $part, $bytes): void {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('house_room_files'))");
            // The same file under another name moves there.
            HouseRoomFile::query()->where('revision', $revision)->where(static fn ($q) => $q->where('part', $part)->orWhere('room', '!=', $room))->delete();
            HouseRoomFile::query()->create(['room' => $room, 'level' => $level, 'revision' => $revision, 'part' => $part, 'bytes' => strlen($bytes), 'content' => base64_encode($bytes)]);
            $whole = HouseRoomFile::query()->where('revision', $revision)->count() === count(self::PARTS);
            // A file that was never finished does not stay behind either.
            $shown = $whole ? $revision : $this->revision($room);
            HouseRoomFile::query()->where('room', $room)->whereNotIn('revision', array_filter([$revision, $shown]))->delete();
        });
    }

    public function remove(string $room): void
    {
        HouseRoomFile::query()->where('room', $room)->delete();
    }

    /**
     * The newest file of one room that has all of its parts.
     *
     * @param  Collection<int, HouseRoomFile>  $files
     * @return StoredRoom|null
     */
    private static function whole(Collection $files): ?array
    {
        foreach ($files->groupBy('revision') as $parts) {
            $first = $parts->first();
            if ($first === null || $parts->count() < count(self::PARTS)) {
                continue;
            }
            $bytes = [];
            foreach ($parts as $part) {
                $bytes[$part->part] = $part->bytes;
            }

            return ['room' => $first->room, 'level' => $first->level, 'revision' => $first->revision, 'bytes' => $bytes, 'uploaded_at' => $first->created_at?->utc()->toIso8601ZuluString()];
        }

        return null;
    }
}
