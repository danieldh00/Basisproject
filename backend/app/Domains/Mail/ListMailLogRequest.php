<?php

namespace App\Domains\Mail;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListMailLogRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Only `failed` filters; no value lists everything.
            'status' => ['sometimes', 'string', Rule::in([MailLogEntry::FAILED])],
        ];
    }
}
