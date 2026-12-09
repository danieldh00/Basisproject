<?php

namespace App\Domains\Report\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filter of the reports list: open (default), closed or all, optionally one project. */
final class ListReportsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::in(['open', 'closed', 'all'])],
            'project' => ['sometimes', 'uuid'],
        ];
    }
}
