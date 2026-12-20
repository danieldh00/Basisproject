<?php

namespace App\Domains\Wine;

use Illuminate\Foundation\Http\FormRequest;

final class SaveQuizRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return TasteQuiz::rules();
    }
}
