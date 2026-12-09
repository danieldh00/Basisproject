<?php

namespace App\Domains\Report\Http;

use App\Domains\Report\ReportComment;
use Illuminate\Foundation\Http\FormRequest;

final class CommentReportRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:'.ReportComment::MAX_LENGTH]];
    }
}
