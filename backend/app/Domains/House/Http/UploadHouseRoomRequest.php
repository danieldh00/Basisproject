<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseRoomTicket;

/** The same check of the file as an upload in the dashboard, but the right comes from a ticket (ADR 0093). */
final class UploadHouseRoomRequest extends StoreHouseRoomRequest
{
    private ?string $ownerId = null;

    /** Runs before the rules, so without a ticket nobody learns anything about the file they send. */
    public function authorize(HouseRoomTicket $tickets): bool
    {
        $revision = $this->input('revision');
        $this->ownerId = is_string($revision) ? $tickets->owner($this->ticket(), $revision)?->id : null;

        return $this->ownerId !== null;
    }

    public function ticket(): string
    {
        return $this->header(HouseRoomTicket::HEADER) ?? '';
    }

    public function ownerId(): ?string
    {
        return $this->ownerId;
    }
}
