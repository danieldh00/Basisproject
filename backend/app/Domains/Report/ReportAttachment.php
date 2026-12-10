<?php

namespace App\Domains\Report;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An image with a report (ADR 0028): a screenshot of the reporter, or a mockup option (A, B, C …) of the builder with a
 * title and optionally a link to a claude.ai artifact. `content` holds the re-encoded image as base64 (see ReportImage).
 *
 * @property string $id
 * @property string $report_id
 * @property string|null $user_id
 * @property string $kind
 * @property string|null $label
 * @property string|null $title
 * @property string|null $artifact_url
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property int $size
 * @property string $content
 * @property CarbonImmutable $created_at
 */
final class ReportAttachment extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    /** Everything but the image itself, for lists. */
    public const array META_COLUMNS = ['id', 'report_id', 'user_id', 'kind', 'label', 'title', 'artifact_url', 'mime', 'width', 'height', 'size', 'created_at'];

    /** Screenshots per report, and mockup options (A to H) per report. */
    public const int MAX_SCREENSHOTS = 5;

    public const int MAX_OPTIONS = 8;

    /** Length of the description of a screenshot (or the title of an option), the width of the title column (ADR 0040). */
    public const int MAX_DESCRIPTION = 200;

    protected $table = 'report_attachments';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'size' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
