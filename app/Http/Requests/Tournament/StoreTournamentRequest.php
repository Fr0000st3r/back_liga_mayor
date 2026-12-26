<?php

namespace App\Http\Requests\Tournament;

use Illuminate\Foundation\Http\FormRequest;

class StoreTournamentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id'            => ['required', 'integer', 'exists:categories,id'],
            'name'                   => ['required', 'string', 'min:3', 'max:100'],
            'tournament_type_id'     => ['required', 'integer', 'exists:tournament_types,id'],
            'current_stage_id'       => ['nullable', 'integer', 'exists:stages,id'],
            'has_return_leg'         => ['nullable', 'boolean'],
            'has_playoffs'           => ['nullable', 'boolean'],
            'playoff_teams_count'    => ['nullable', 'required_if:has_playoffs,true', 'integer', 'in:2,4,8,16'],
            'playoff_has_return_leg' => ['nullable', 'boolean'],
            'points_per_win'         => ['nullable', 'integer', 'min:0', 'max:10'],
            'points_per_draw'        => ['nullable', 'integer', 'min:0', 'max:10'],
            'points_per_loss'        => ['nullable', 'integer', 'min:0', 'max:10'],
            'points_per_penalty_win' => ['nullable', 'integer', 'min:0', 'max:10'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.required'           => 'La categoría es obligatoria.',
            'category_id.exists'             => 'La categoría seleccionada no existe.',
            'name.required'                  => 'El nombre del torneo es obligatorio.',
            'name.min'                       => 'El nombre del torneo debe tener al menos :min caracteres.',
            'name.max'                       => 'El nombre del torneo no puede exceder :max caracteres.',
            'tournament_type_id.required'    => 'El tipo de torneo es obligatorio.',
            'tournament_type_id.exists'      => 'El tipo de torneo seleccionado no existe.',
            'current_stage_id.exists'        => 'La etapa seleccionada no existe.',
            'playoff_teams_count.required_if'=> 'Debes especificar el número de clasificados a liguilla (2, 4, 8 o 16).',
            'playoff_teams_count.in'         => 'El número de finalistas en liguilla debe ser 2, 4, 8 o 16.',
        ];
    }
}
