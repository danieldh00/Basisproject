<?php

namespace App\Domains\Report\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the owner changes in the dashboard: back to accepted, or rejected with a reason. Builders use MCP. */
final class ReportStatusRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['accepted', 'rejected'])],
            'reason' => ['required_if:status,rejected', 'nullable', 'string', 'max:1000'],
        ];
    }
}
