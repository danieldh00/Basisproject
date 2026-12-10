<?php

namespace App\Domains\Microsoft\Http;

use App\Domains\Microsoft\Setup\ExchangeProvisioner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The shared mailbox to use (and make, when it does not exist). Lower case, so the same address is never two. */
final class ConnectMicrosoftRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $mailbox = $this->input('mailbox');
        if (is_string($mailbox)) {
            $this->merge(['mailbox' => strtolower(trim($mailbox))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['mailbox' => ['required', 'string', 'max:254']];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $mailbox = $this->input('mailbox');
            if (is_string($mailbox) && ! $validator->errors()->has('mailbox') && ! ExchangeProvisioner::validMailbox($mailbox)) {
                $validator->errors()->add('mailbox', __('microsoft.mailbox_invalid'));
            }
        }];
    }
}
