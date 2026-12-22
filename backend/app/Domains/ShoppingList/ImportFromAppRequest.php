<?php

namespace App\Domains\ShoppingList;

use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ImportFromAppRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->role === UserRole::Owner;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['replace' => ['sometimes', 'boolean']];
    }
}
