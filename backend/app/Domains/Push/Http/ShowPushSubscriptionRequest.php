<?php

namespace App\Domains\Push\Http;

use Illuminate\Foundation\Http\FormRequest;

final class ShowPushSubscriptionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['endpoint' => ['sometimes', 'string', 'max:1000']];
    }
}
