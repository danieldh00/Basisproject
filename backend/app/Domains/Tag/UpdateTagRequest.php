<?php

namespace App\Domains\Tag;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Renames a tag or changes its colour. A name another tag already has is refused (no silent merge).
 */
final class UpdateTagRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        if (is_string($name)) {
            $this->merge(['name' => TagName::normalize($name)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tag = $this->route('tag');

        return [
            'name' => ['sometimes', 'required', ...TagName::rules(), Rule::unique('tags', 'name')->ignore(is_string($tag) ? $tag : null)],
            'color' => ['sometimes', Rule::enum(TagColor::class)],
        ];
    }
}
