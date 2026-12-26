<?php

namespace App\Http\Requests\Team;

use Illuminate\Foundation\Http\FormRequest;

class StoreTeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'      => ['required', 'string', 'min:2', 'max:100'],
            'league_id' => ['nullable', 'integer', 'exists:leagues,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'      => 'El nombre del equipo es obligatorio.',
            'name.string'        => 'El nombre del equipo debe ser una cadena de texto.',
            'name.min'           => 'El nombre del equipo debe tener al menos :min caracteres.',
            'name.max'           => 'El nombre del equipo no puede exceder :max caracteres.',
            'league_id.required' => 'El ID de la liga es obligatorio.',
            'league_id.integer'  => 'El ID de la liga debe ser un número entero.',
            'league_id.exists'   => 'La liga seleccionada no existe.',
        ];
    }
}
