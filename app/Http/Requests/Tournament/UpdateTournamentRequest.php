<?php

namespace App\Http\Requests\Tournament;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTournamentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'                   => ['sometimes', 'string', 'min:3', 'max:100'],
            'has_return_leg'         => ['sometimes', 'boolean'],
            'has_playoffs'           => ['sometimes', 'boolean'],
            'playoff_teams_count'    => ['sometimes', 'nullable', 'integer', 'in:2,4,8,16'],
            'playoff_has_return_leg' => ['sometimes', 'boolean'],
            'tournament_type_id'     => ['prohibited'],
            'points_per_win'         => ['prohibited'],
            'points_per_draw'        => ['prohibited'],
            'points_per_loss'        => ['prohibited'],
            'points_per_penalty_win' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.min'                       => 'El nombre del torneo debe tener al menos :min caracteres.',
            'name.max'                       => 'El nombre del torneo no puede exceder :max caracteres.',
            'playoff_teams_count.in'         => 'El número de finalistas en liguilla debe ser 2, 4, 8 o 16.',
            'tournament_type_id.prohibited'  => 'El formato del torneo no se puede modificar.',
            'points_per_win.prohibited'      => 'El sistema de puntos no se puede modificar.',
            'points_per_draw.prohibited'     => 'El sistema de puntos no se puede modificar.',
            'points_per_loss.prohibited'     => 'El sistema de puntos no se puede modificar.',
            'points_per_penalty_win.prohibited' => 'El sistema de puntos no se puede modificar.',
        ];
    }
}
