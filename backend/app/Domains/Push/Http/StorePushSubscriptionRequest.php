<?php

namespace App\Domains\Push\Http;

use App\Domains\Push\Base64Url;
use App\Domains\Push\PushSender;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class StorePushSubscriptionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $base64 = static fn (int $bytes): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($bytes): void {
            if (! is_string($value) || strlen((string) Base64Url::decode($value)) !== $bytes) {
                $fail(__('pwa.invalid_key'));
            }
        };

        return [
            'endpoint' => ['required', 'string', 'max:1000', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! PushSender::isAllowedEndpoint($value)) {
                    $fail(__('pwa.invalid_endpoint'));
                }
            }],
            'keys' => ['required', 'array:p256dh,auth'],
            'keys.p256dh' => ['required', 'string', $base64(65)],
            'keys.auth' => ['required', 'string', $base64(16)],
        ];
    }
}
