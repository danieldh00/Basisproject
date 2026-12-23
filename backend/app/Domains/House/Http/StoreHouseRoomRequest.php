<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseRoom;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * One part of a lifelike room (ADR 0092). The page reads every field with its own schema before it draws; here only the
 * size and the first bytes are checked, and it is never served as anything but plain bytes.
 */
class StoreHouseRoomRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        abort_unless(in_array($this->route('part'), HouseRoom::PARTS, true), 404);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [...$this->place(),
            'revision' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
            'file' => ['bail', 'required', 'file', 'max:'.HouseRoom::MAX_KILOBYTES, function (string $attribute, mixed $value, Closure $fail): void {
                if (! $value instanceof UploadedFile || ! str_starts_with($value->getContent(), HouseRoom::MARK)) {
                    $fail(__('house.room'));
                }
            }],
        ];
    }

    /**
     * Which room this is and where it lies.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function place(): array
    {
        return [
            'room' => ['required', 'string', 'regex:'.HouseRoom::NAME],
            'level' => ['required', 'integer', 'min:0', 'max:'.HouseRoom::MAX_LEVEL],
        ];
    }

    public function room(): string
    {
        return $this->string('room')->toString();
    }

    public function level(): int
    {
        return $this->integer('level');
    }

    public function revision(): string
    {
        return $this->string('revision')->toString();
    }

    public function bytes(): string
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file->getContent() : '';
    }
}
