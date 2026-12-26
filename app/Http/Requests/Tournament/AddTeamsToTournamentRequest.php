<?php

namespace App\Http\Requests\Tournament;

use Illuminate\Foundation\Http\FormRequest;

class AddTeamsToTournamentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'team_id'              => ['nullable', 'integer', 'exists:teams,id', 'required_without:team_ids'],
            'team_ids'             => ['nullable', 'array', 'required_without:team_id'],
            'team_ids.*'           => ['integer', 'exists:teams,id'],
            'past_rounds_strategy' => ['nullable', 'string', 'in:pending_matches,loss_points'],
        ];
    }

    public function messages(): array
    {
        return [
            'team_id.required_without'   => 'Debes proporcionar al menos un equipo (team_id o team_ids).',
            'team_id.exists'             => 'El equipo seleccionado no existe.',
            'team_ids.required_without'  => 'Debes proporcionar al menos un equipo (team_id o team_ids).',
            'team_ids.array'             => 'El listado de equipos debe ser un arreglo.',
            'team_ids.*.exists'          => 'Uno o más equipos seleccionados no existen.',
            'past_rounds_strategy.in'    => 'La estrategia para jornadas pasadas debe ser: pending_matches o loss_points.',
        ];
    }
}
