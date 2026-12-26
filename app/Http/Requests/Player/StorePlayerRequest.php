<?php

namespace App\Http\Requests\Player;

use Illuminate\Foundation\Http\FormRequest;

class StorePlayerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'       => ['required', 'string', 'min:2', 'max:100'],
            'last_name'  => ['required', 'string', 'min:2', 'max:100'],
            'number'     => ['required', 'integer', 'min:0', 'max:999'],
            'team_id'    => ['required', 'integer', 'exists:teams,id'],
            'birth_date' => ['nullable', 'date'],
            'photo'      => ['nullable', 'image', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'      => 'El nombre del jugador es obligatorio.',
            'name.string'        => 'El nombre debe ser una cadena de texto.',
            'name.min'           => 'El nombre debe tener al menos :min caracteres.',
            'name.max'           => 'El nombre no puede exceder :max caracteres.',
            'last_name.required' => 'El apellido del jugador es obligatorio.',
            'last_name.string'   => 'El apellido debe ser una cadena de texto.',
            'last_name.min'      => 'El apellido debe tener al menos :min caracteres.',
            'last_name.max'      => 'El apellido no puede exceder :max caracteres.',
            'number.required'    => 'El número de camiseta es obligatorio.',
            'number.integer'     => 'El número debe ser un número entero.',
            'number.min'         => 'El número debe ser mayor o igual a :min.',
            'number.max'         => 'El número no puede exceder :max.',
            'team_id.required'   => 'El ID del equipo es obligatorio.',
            'team_id.integer'    => 'El ID del equipo debe ser un número entero.',
            'team_id.exists'     => 'El equipo seleccionado no existe.',
            'birth_date.date'    => 'La fecha de nacimiento debe ser una fecha válida.',
            'photo.image'        => 'La fotografía debe ser una imagen válida.',
            'photo.max'          => 'La fotografía no puede pesar más de 2 MB.',
        ];
    }
}
