<?php

namespace App\Http\Requests\Venue;

use Illuminate\Foundation\Http\FormRequest;

class StoreVenueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'address'      => ['required', 'string', 'min:5', 'max:255'],
            'location_url' => ['nullable', 'string', 'url', 'max:500'],
            'league_id'    => ['nullable', 'integer', 'exists:leagues,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'address.required' => 'La dirección de la sede es obligatoria.',
            'address.string'   => 'La dirección debe ser una cadena de texto.',
            'address.min'      => 'La dirección debe tener al menos :min caracteres.',
            'address.max'      => 'La dirección no puede exceder :max caracteres.',
        ];
    }
}
