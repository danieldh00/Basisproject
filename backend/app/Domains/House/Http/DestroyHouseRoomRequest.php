<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseRoom;
use Illuminate\Foundation\Http\FormRequest;

/** Which lifelike room goes (ADR 0095); without a name nothing is removed. */
final class DestroyHouseRoomRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['room' => ['required', 'string', 'regex:'.HouseRoom::NAME]];
    }

    public function room(): string
    {
        return $this->string('room')->toString();
    }
}
