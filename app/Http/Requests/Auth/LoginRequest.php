<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email'    => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required'    => 'El usuario o correo electrónico es obligatorio.',
            'email.string'      => 'El usuario o correo electrónico no tiene un formato válido.',
            'email.max'         => 'El usuario o correo electrónico es demasiado largo.',
            'password.required' => 'La contraseña es obligatoria.',
        ];
    }
}
