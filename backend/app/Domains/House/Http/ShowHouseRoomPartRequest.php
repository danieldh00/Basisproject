<?php

namespace App\Domains\House\Http;

use Illuminate\Foundation\Http\FormRequest;

/** Which room file a part is asked from, so the parts of two files are never mixed. */
final class ShowHouseRoomPartRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['revision' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/']];
    }

    public function revision(): string
    {
        return $this->string('revision')->toString();
    }
}
