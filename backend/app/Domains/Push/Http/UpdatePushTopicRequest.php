<?php

namespace App\Domains\Push\Http;

use App\Domains\Push\PushTopic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePushTopicRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'topic' => ['required', 'string', Rule::enum(PushTopic::class)],
            'enabled' => ['required', 'boolean'],
        ];
    }
}
