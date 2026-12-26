<?php

namespace Database\Seeders;

use App\Models\Stage;
use App\Models\TournamentType;
use Illuminate\Database\Seeder;

class TournamentTypeAndStageSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Eliminación Directa
        $knockout = TournamentType::firstOrCreate(
            ['id' => 1],
            ['name' => 'Eliminación Directa']
        );

        $knockoutStages = [
            'Registro e Inscripción',
            'Dieciseisavos de Final',
            'Octavos de Final',
            'Cuartos de Final',
            'Semifinales',
            'Final',
            'Finalizado',
        ];

        foreach ($knockoutStages as $stageName) {
            Stage::firstOrCreate([
                'tournament_type_id' => $knockout->id,
                'name'               => $stageName,
            ]);
        }

        // 2. Todos contra Todos
        $roundRobin = TournamentType::firstOrCreate(
            ['id' => 2],
            ['name' => 'Todos contra Todos']
        );

        $roundRobinStages = [
            'Registro e Inscripción',
            'Fase Regular',
            'Liguilla - Octavos de Final',
            'Liguilla - Cuartos de Final',
            'Liguilla - Semifinales',
            'Liguilla - Final',
            'Finalizado',
        ];

        foreach ($roundRobinStages as $stageName) {
            Stage::firstOrCreate([
                'tournament_type_id' => $roundRobin->id,
                'name'               => $stageName,
            ]);
        }
    }
}
