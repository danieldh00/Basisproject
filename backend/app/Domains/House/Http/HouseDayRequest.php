<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseDay;
use Illuminate\Foundation\Http\FormRequest;

/** Which day the page wants to look back at: today or earlier. */
final class HouseDayRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['date' => ['required', 'string', 'date_format:Y-m-d', 'after:2015-01-01', 'before:tomorrow Europe/Amsterdam']];
    }

    public function day(): HouseDay
    {
        return HouseDay::on($this->string('date')->toString());
    }
}
