<?php

namespace App\Http\Requests\League;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLeagueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'        => ['sometimes', 'string', 'min:3', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'logo'        => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.string'  => 'El nombre de la liga debe ser una cadena de texto.',
            'name.min'     => 'El nombre de la liga debe tener al menos 3 caracteres.',
            'name.max'     => 'El nombre de la liga no puede superar los 100 caracteres.',
        ];
    }
}
