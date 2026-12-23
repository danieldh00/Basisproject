<?php

namespace App\Domains\House;

use Illuminate\Support\Facades\DB;

/**
 * The one lifelike room of the 3D house (ADR 0092). It comes in parts, because together they are larger than one upload may
 * be; the page gets a room only once all its parts are there, and until then keeps the one before.
 */
final class HouseRoom
{
    /** What every screen needs, and the pictures for a small or a large one. */
    public const array PARTS = ['shared', 'phone', 'desktop'];

    /** The first bytes of every part. */
    public const string MARK = 'KAMER001';

    public const int MAX_KILOBYTES = 7168;

    /**
     * @return array{revision: string, bytes: array<string, int>, uploaded_at: string|null}|null
     */
    public function current(): ?array
    {
        $rows = HouseRoomFile::query()->select(['revision', 'part', 'bytes', 'created_at'])->orderByDesc('created_at')->limit(12)->get();
        foreach ($rows->groupBy('revision') as $revision => $parts) {
            if ($parts->count() < count(self::PARTS)) {
                continue;
            }
            $bytes = [];
            foreach ($parts as $part) {
                $bytes[$part->part] = $part->bytes;
            }

            return ['revision' => (string) $revision, 'bytes' => $bytes, 'uploaded_at' => $parts->first()?->created_at?->utc()->toIso8601ZuluString()];
        }

        return null;
    }

    public function read(string $revision, string $part): ?string
    {
        $content = HouseRoomFile::query()->select(['id', 'content'])->where('revision', $revision)->where('part', $part)->first()?->content;

        return $content === null ? null : (base64_decode($content, true) ?: null);
    }

    /** Keeps one part. The last one of a file makes that file the room, and only then the older ones go. */
    public function keep(string $revision, string $part, string $bytes): void
    {
        DB::transaction(function () use ($revision, $part, $bytes): void {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('house_room_files'))");
            HouseRoomFile::query()->where('revision', $revision)->where('part', $part)->delete();
            HouseRoomFile::query()->create(['revision' => $revision, 'part' => $part, 'bytes' => strlen($bytes), 'content' => base64_encode($bytes)]);
            $whole = HouseRoomFile::query()->where('revision', $revision)->count() === count(self::PARTS);
            // A file that was never finished does not stay behind either.
            $shown = $whole ? $revision : ($this->current()['revision'] ?? null);
            HouseRoomFile::query()->whereNotIn('revision', array_filter([$revision, $shown]))->delete();
        });
    }

    public function remove(): void
    {
        HouseRoomFile::query()->delete();
    }
}
