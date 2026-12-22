<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseHistory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which history the page wants: a period with a date in it, or the last 24 hours of one device (ADR 0079). */
final class HouseHistoryRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'period' => ['required_without:device', 'prohibits:device', 'string', Rule::in(array_keys(HouseHistory::PERIODS))],
            'date' => ['required_with:period', 'string', 'date_format:Y-m-d', 'after:2015-01-01', 'before:tomorrow Europe/Amsterdam'],
            'device' => ['string', 'regex:/\A[a-z0-9-]{1,40}\z/'],
        ];
    }

    public function history(): HouseHistory
    {
        return $this->filled('device')
            ? HouseHistory::device($this->string('device')->toString())
            : HouseHistory::period($this->string('period')->toString(), $this->string('date')->toString());
    }
}
