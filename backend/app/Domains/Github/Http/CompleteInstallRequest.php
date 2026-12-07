<?php

namespace App\Domains\Github\Http;

use Illuminate\Foundation\Http\FormRequest;

/** The query of GitHub's redirect after installing the app, passed on by the SPA. */
final class CompleteInstallRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'installation_id' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'state' => ['required', 'string', 'size:40'],
        ];
    }
}
