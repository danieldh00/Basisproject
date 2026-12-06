<?php

namespace App\Domains\ExternalSource\Http;

use Illuminate\Foundation\Http\FormRequest;

final class StoreSourceRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return SourceInput::rules(null, false);
    }
}
