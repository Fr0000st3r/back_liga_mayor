<?php

namespace App\Http\Requests\League;

use Illuminate\Foundation\Http\FormRequest;

class StoreLeagueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la liga es obligatorio.',
            'name.string'   => 'El nombre de la liga debe ser un texto.',
            'name.min'      => 'El nombre de la liga debe tener al menos :min caracteres.',
            'name.max'      => 'El nombre de la liga no puede exceder :max caracteres.',
        ];
    }
}
