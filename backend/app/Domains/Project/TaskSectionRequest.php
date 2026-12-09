<?php

namespace App\Domains\Project;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Create (name required) or update (name and/or position) a task section.
 */
final class TaskSectionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'required', 'string', 'max:100'],
            // An update must change something: name, position or both.
            'position' => [$creating ? 'sometimes' : 'required_without:name', 'integer', 'between:0,1000'],
        ];
    }
}
