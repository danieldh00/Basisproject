<?php

namespace App\Domains\Github\Http;

use Illuminate\Foundation\Http\FormRequest;

/** The query of GitHub's redirect after creating the app, passed on by the SPA. */
final class CompleteManifestRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,100}$/'],
            'state' => ['required', 'string', 'size:40'],
        ];
    }
}
