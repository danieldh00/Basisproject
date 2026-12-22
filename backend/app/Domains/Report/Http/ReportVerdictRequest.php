<?php

namespace App\Domains\Report\Http;

use App\Domains\Report\ReportComment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** "Akkoord" or "Niet goed" on a task to test (ADR 0074). "round" is the test round the person looked at. */
final class ReportVerdictRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'verdict' => ['required', 'string', Rule::in(['approve', 'reject'])],
            'round' => ['required', 'integer', 'min:1'],
            'reason' => ['required_if:verdict,reject', 'nullable', 'string', 'max:'.(ReportComment::MAX_LENGTH - 20)],
        ];
    }
}
