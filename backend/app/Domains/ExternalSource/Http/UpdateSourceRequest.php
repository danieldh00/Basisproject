<?php

namespace App\Domains\ExternalSource\Http;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateSourceRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $source = $this->route('source');

        return SourceInput::rules(is_string($source) ? $source : null, true);
    }
}
