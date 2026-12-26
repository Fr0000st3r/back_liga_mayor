<?php

namespace App\Http\Requests\Tournament;

use Illuminate\Foundation\Http\FormRequest;

class GenerateFixtureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'allow_double_match' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'allow_double_match.boolean' => 'El campo allow_double_match debe ser verdadero o falso.',
        ];
    }
}
