<?php

namespace App\Http\Requests\Tournament;

use Illuminate\Foundation\Http\FormRequest;

class RecordMatchScoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'local_score'            => ['required', 'integer', 'min:0', 'max:255'],
            'visitor_score'          => ['required', 'integer', 'min:0', 'max:255'],
            'penalty_winner_team_id' => ['nullable', 'integer', 'exists:teams,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'local_score.required'   => 'El marcador del equipo local es obligatorio.',
            'local_score.integer'    => 'El marcador local debe ser un número entero.',
            'local_score.min'        => 'El marcador local no puede ser negativo.',
            'visitor_score.required' => 'El marcador del equipo visitante es obligatorio.',
            'visitor_score.integer'  => 'El marcador visitante debe ser un número entero.',
            'visitor_score.min'              => 'El marcador visitante no puede ser negativo.',
            'penalty_winner_team_id.integer' => 'El ganador en penales debe ser un ID de equipo válido.',
            'penalty_winner_team_id.exists'  => 'El equipo seleccionado como ganador en penales no existe.',
        ];
    }
}
