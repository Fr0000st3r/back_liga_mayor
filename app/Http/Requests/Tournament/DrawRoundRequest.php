<?php

namespace App\Http\Requests\Tournament;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DrawRoundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'team_ids'   => ['required', 'array', 'min:2'],
            'team_ids.*' => ['integer', 'distinct', 'exists:teams,id'],
            'odd_team_id' => ['nullable', 'integer', 'exists:teams,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'team_ids.required'   => 'El listado de equipos es obligatorio.',
            'team_ids.array'      => 'El listado de equipos debe ser un arreglo de identificadores.',
            'team_ids.min'        => 'Debes proporcionar al menos 2 equipos para realizar el sorteo de la jornada.',
            'team_ids.*.integer'  => 'Cada identificador de equipo debe ser un número entero.',
            'team_ids.*.distinct' => 'No puedes repetir equipos en el listado del sorteo.',
            'team_ids.*.exists'   => 'Uno o más equipos seleccionados no existen en la base de datos.',
            'odd_team_id.integer' => 'El identificador del equipo para jornada doble debe ser un número entero.',
            'odd_team_id.exists'  => 'El equipo seleccionado para jornada doble no existe.',
        ];
    }

    /**
     * Valida la regla de paridad: si la cantidad de equipos es impar,
     * odd_team_id es obligatorio y debe encontrarse dentro de team_ids.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $teamIds = $this->input('team_ids');

                if (! is_array($teamIds) || count($teamIds) < 2) {
                    return;
                }

                $isOdd = (count($teamIds) % 2 !== 0);
                $oddTeamId = $this->input('odd_team_id');

                if ($isOdd) {
                    if (empty($oddTeamId)) {
                        $validator->errors()->add(
                            'odd_team_id',
                            'La cantidad de equipos es impar (' . count($teamIds) . '). Debes especificar qué equipo jugará doble jornada mediante el parámetro odd_team_id.'
                        );
                    } elseif (! in_array((int) $oddTeamId, array_map('intval', $teamIds), true)) {
                        $validator->errors()->add(
                            'odd_team_id',
                            'El equipo especificado para jornada doble (odd_team_id: ' . $oddTeamId . ') debe estar incluido dentro del arreglo team_ids.'
                        );
                    }
                }
            },
        ];
    }
}
