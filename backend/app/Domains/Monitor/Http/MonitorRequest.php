<?php

namespace App\Domains\Monitor\Http;

use App\Domains\Monitor\Monitor;
use App\Domains\Monitor\MonitorUrl;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add or change a monitor (ADR 0071). The kind cannot change afterwards; the address must be an http(s) address that
 * is not loopback or link-local (MonitorUrl); up to five mail addresses.
 */
final class MonitorRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $required = $creating ? 'required' : 'sometimes';
        $current = $this->route('monitor');

        return [
            'name' => [$required, 'string', 'min:1', 'max:80', Rule::unique('monitors', 'name')->ignore(is_string($current) ? $current : null)],
            'kind' => $creating ? ['required', Rule::in(['health', 'http'])] : ['prohibited'],
            'url' => [$required, 'string', 'max:500', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! MonitorUrl::acceptable(trim($value))) {
                    $fail(__('monitors.url_invalid'));
                }
            }],
            'project_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('projects', 'id')->whereNull('archived_at')],
            'enabled' => ['sometimes', 'boolean'],
            // Maintenance: null un-mutes; at most 30 days ahead so a forgotten mute cannot hide an outage for good.
            'muted_until' => ['sometimes', 'nullable', 'date', 'after:now', 'before:+31 days'],
            'expected_status' => ['sometimes', 'integer', 'between:100,599'],
            'min_level' => ['sometimes', Rule::in(Monitor::LEVELS)],
            'notify_emails' => ['sometimes', 'array', 'max:'.Monitor::MAX_EMAILS],
            'notify_emails.*' => ['string', 'email:rfc', 'max:200', 'distinct:ignore_case'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['name', 'url'] as $key) {
            if (is_string($this->input($key))) {
                $merge[$key] = trim($this->input($key));
            }
        }
        if (is_array($this->input('notify_emails'))) {
            $merge['notify_emails'] = array_values(array_filter(array_map(static fn (mixed $address): mixed => is_string($address) ? strtolower(trim($address)) : $address, $this->input('notify_emails')), static fn (mixed $address): bool => $address !== ''));
        }
        $this->merge($merge);
    }
}
