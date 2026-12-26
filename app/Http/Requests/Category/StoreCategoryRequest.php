<?php

namespace App\Http\Requests\Category;

use Illuminate\Foundation\Http\FormRequest;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'league_id'   => ['nullable', 'integer', 'exists:leagues,id'],
            'name'        => ['required', 'string', 'min:2', 'max:100'],
            'gender'      => ['nullable', 'string', 'max:1'],
            'min_age'     => ['nullable', 'integer', 'min:0', 'max:120'],
            'max_age'     => ['nullable', 'integer', 'gte:min_age', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'    => 'El nombre de la categoría es obligatorio.',
            'name.min'         => 'El nombre de la categoría debe tener al menos :min caracteres.',
            'name.max'         => 'El nombre de la categoría no puede exceder :max caracteres.',
            'max_age.gte'      => 'La edad máxima debe ser mayor o igual a la edad mínima.',
            'description.max'  => 'La descripción no puede exceder :max caracteres.',
        ];
    }
}
