<?php

namespace App\Domains\Report\Http;

use App\Domains\Report\ReportAttachment;
use Illuminate\Foundation\Http\FormRequest;

/** One screenshot added to a report in the dashboard (ADR 0040): base64, as when filing, and a short description. */
final class AddScreenshotRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'image' => ['required', 'string', 'max:'.StoreReportRequest::MAX_SCREENSHOT_BASE64],
            'description' => ['nullable', 'string', 'max:'.ReportAttachment::MAX_DESCRIPTION],
        ];
    }
}
