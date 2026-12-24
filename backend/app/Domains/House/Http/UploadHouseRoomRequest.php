<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseRoomTicket;
use App\Models\User;

/** The same check of the file as an upload in the dashboard, but the right comes from a ticket (ADR 0093). */
final class UploadHouseRoomRequest extends StoreHouseRoomRequest
{
    /** @var array{owner: User, room: string, level: int, light: array{base: string, parts: int}|null}|null */
    private ?array $given = null;

    /** Runs before the rules, so without a ticket nobody learns anything about the file they send. */
    public function authorize(HouseRoomTicket $tickets): bool
    {
        $revision = $this->input('revision');
        $this->given = is_string($revision) ? $tickets->open($this->ticket(), $revision) : null;

        return $this->given !== null;
    }

    /** The ticket says which room it is for, not the sender. */
    protected function place(): array
    {
        return [];
    }

    public function room(): string
    {
        return $this->given['room'] ?? '';
    }

    public function level(): int
    {
        return $this->given['level'] ?? 0;
    }

    public function ticket(): string
    {
        return $this->header(HouseRoomTicket::HEADER) ?? '';
    }

    public function ownerId(): ?string
    {
        return $this->given['owner']->id ?? null;
    }
}
