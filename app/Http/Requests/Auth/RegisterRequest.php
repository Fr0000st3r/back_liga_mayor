<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'               => ['required', 'string', 'max:100', 'unique:users,name'],
            'email'              => ['required', 'email', 'max:255', 'unique:users,email'],
            'password'           => ['required', 'string', 'min:8', 'confirmed'],
            'first_name'         => ['required', 'string', 'max:100'],
            'last_name'          => ['required', 'string', 'max:100'],
            'league_name'        => ['nullable', 'string', 'min:3', 'max:100', 'unique:leagues,name'],
            'league_description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'       => 'El nombre de usuario es obligatorio.',
            'name.unique'         => 'El nombre de usuario ya está en uso.',
            'email.required'      => 'El correo electrónico es obligatorio.',
            'email.unique'        => 'El correo electrónico ya está registrado.',
            'password.required'   => 'La contraseña es obligatoria.',
            'password.min'        => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed'  => 'La confirmación de contraseña no coincide.',
            'first_name.required' => 'El nombre de la persona responsable es obligatorio.',
            'last_name.required'  => 'El apellido de la persona responsable es obligatorio.',
        ];
    }
}
