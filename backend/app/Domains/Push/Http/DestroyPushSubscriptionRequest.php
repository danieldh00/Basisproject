<?php

namespace App\Domains\Push\Http;

use Illuminate\Foundation\Http\FormRequest;

final class DestroyPushSubscriptionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['endpoint' => ['required', 'string', 'max:1000']];
    }
}
