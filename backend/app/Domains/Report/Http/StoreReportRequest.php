<?php

namespace App\Domains\Report\Http;

use App\Domains\Report\Report;
use App\Domains\Report\ReportAttachment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new report from the dashboard; screenshots as base64, the same as over MCP. */
final class StoreReportRequest extends FormRequest
{
    /** Base64 of all screenshots together: ~5 MB of images, below the 8 MB request body. */
    public const int MAX_SCREENSHOT_BASE64 = 7_000_000;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'project' => ['required', 'uuid'],
            'type' => ['required', 'string', Rule::in(Report::TYPES)],
            'priority' => ['sometimes', 'string', Rule::in(Report::PRIORITIES)],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'page' => ['nullable', 'string', 'max:200'],
            'device' => ['nullable', 'string', Rule::in(Report::DEVICES)],
            'screenshots' => ['sometimes', 'array', 'max:'.ReportAttachment::MAX_SCREENSHOTS],
            'screenshots.*' => ['string', 'max:'.self::MAX_SCREENSHOT_BASE64],
        ];
    }
}
