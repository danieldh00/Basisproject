<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseLight;
use App\Domains\House\HouseRoom;
use App\Domains\House\HouseRoomTicket;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** One part of a package for the light of a room; the right and everything about the room come from the ticket (ADR 0104). */
final class UploadHouseLightRequest extends FormRequest
{
    /** @var array{owner: User, room: string, level: int, light: array{base: string, parts: int}|null}|null */
    private ?array $given = null;

    public function authorize(HouseRoomTicket $tickets): bool
    {
        $revision = $this->input('revision');
        $this->given = is_string($revision) && HouseLight::available() ? $tickets->open($this->ticket(), $revision, light: true) : null;

        return $this->given !== null && $this->part() < $this->parts();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'file' => ['bail', 'required', 'file', 'max:'.HouseRoom::MAX_KILOBYTES],
        ];
    }

    public function ticket(): string
    {
        return $this->header(HouseRoomTicket::HEADER) ?? '';
    }

    public function room(): string
    {
        return $this->given['room'] ?? '';
    }

    public function level(): int
    {
        return $this->given['level'] ?? 0;
    }

    public function base(): string
    {
        return $this->given['light']['base'] ?? '';
    }

    public function parts(): int
    {
        return $this->given['light']['parts'] ?? 0;
    }

    /** Counted from 0. Anything else than a number is a part that no ticket has. */
    public function part(): int
    {
        $part = $this->route('part');

        return is_string($part) && preg_match('/\A\d{1,2}\z/', $part) === 1 ? (int) $part : PHP_INT_MAX;
    }

    public function revision(): string
    {
        return $this->string('revision')->toString();
    }

    public function ownerId(): ?string
    {
        return $this->given['owner']->id ?? null;
    }

    public function bytes(): string
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file->getContent() : '';
    }
}
