<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\League;
use App\Models\Stage;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentRoundDraw;
use App\Models\TournamentType;
use App\Models\User;
use Database\Seeders\TournamentTypeAndStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DrawRoundTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private League $league;
    private Category $category;
    private Tournament $tournament;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TournamentTypeAndStageSeeder::class);

        \Illuminate\Support\Facades\DB::table('user_types')->insert([
            ['id' => 1, 'name' => 'Superadmin', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'name' => 'Admin', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'name' => 'Organizador', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Crear usuario organizador (user_type_id = 3)
        $this->user = User::create([
            'user_type_id' => 3,
            'name'         => 'organizador_test',
            'email'        => 'organizador@test.com',
            'password'     => bcrypt('secret123'),
            'is_active'    => true,
        ]);

        // Crear liga del usuario
        $this->league = League::create([
            'owner_id'    => $this->user->id,
            'name'        => 'Liga Demo Test',
            'slug'        => 'liga-demo-test',
            'is_active'   => true,
        ]);

        // Crear categoría
        $this->category = Category::create([
            'league_id' => $this->league->id,
            'name'      => 'Libre Varonil',
            'is_active' => true,
        ]);

        $stageId = Stage::where('tournament_type_id', 2)
            ->where('name', 'like', '%Registro%')
            ->value('id');

        // Crear torneo
        $this->tournament = Tournament::create([
            'league_id'          => $this->league->id,
            'category_id'        => $this->category->id,
            'name'               => 'Torneo Clausura 2026',
            'tournament_type_id' => 2,
            'current_stage_id'   => $stageId,
            'has_return_leg'     => false,
            'has_playoffs'       => true,
            'playoff_teams_count'=> 4,
            'points_per_win'     => 3,
            'points_per_draw'    => 1,
            'points_per_loss'    => 0,
            'status'             => 'draft',
            'is_active'          => true,
        ]);
    }

    private function createTeams(int $count, bool $attachToTournament = true): array
    {
        $teams = [];
        for ($i = 1; $i <= $count; $i++) {
            $team = Team::create([
                'league_id' => $this->league->id,
                'name'      => "Equipo {$i}",
                'is_active' => true,
            ]);
            if ($attachToTournament) {
                $this->tournament->teams()->attach($team->id, ['is_active' => true]);
            }
            $teams[] = $team;
        }
        return $teams;
    }

    public function test_fails_when_teams_are_not_enrolled_in_tournament(): void
    {
        Sanctum::actingAs($this->user);
        // Crear equipos en la liga pero SIN inscribirlos en el torneo
        $teams = $this->createTeams(2, false);

        $response = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => [$teams[0]->id, $teams[1]->id],
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'status'  => false,
                'message' => 'Uno o más equipos seleccionados no se encuentran inscritos (o están inactivos) en este torneo.',
            ]);
    }

    public function test_cannot_draw_round_without_authentication(): void
    {
        $response = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => [1, 2],
        ]);

        $response->assertStatus(401);
    }

    public function test_fails_when_team_count_is_less_than_two(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(1);

        $response = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => [$teams[0]->id],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['team_ids']);
    }

    public function test_fails_when_team_count_is_odd_and_odd_team_id_is_missing(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(3);
        $teamIds = collect($teams)->pluck('id')->all();

        $response = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['odd_team_id']);
    }

    public function test_fails_when_odd_team_id_is_not_in_team_ids(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(4); // 4 equipos
        $teamIds = [$teams[0]->id, $teams[1]->id, $teams[2]->id]; // 3 equipos (impar)
        $externalTeamId = $teams[3]->id; // no está en team_ids

        $response = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids'    => $teamIds,
            'odd_team_id' => $externalTeamId,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['odd_team_id']);
    }

    public function test_successful_draw_round_with_even_teams(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(4);
        $teamIds = collect($teams)->pluck('id')->all();

        $response = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status'  => true,
                'message' => 'Jornada 1 sorteada y generada exitosamente.',
                'data'    => [
                    'round'                    => 1,
                    'total_matches'            => 2,
                    'participating_teams_count'=> 4,
                    'has_double_match'         => false,
                ],
            ]);

        // Verificar que los partidos se guardaron en la BD
        $this->assertDatabaseCount('tournament_matches', 2);

        // Verificar que se registraron los sorteos en tournament_round_draws
        $this->assertDatabaseCount('tournament_round_draws', 4);
        foreach ($teamIds as $id) {
            $this->assertDatabaseHas('tournament_round_draws', [
                'tournament_id' => $this->tournament->id,
                'team_id'       => $id,
                'round'         => 1,
            ]);
        }

        // Verificar que el torneo cambió a in_progress
        $this->assertEquals('in_progress', $this->tournament->fresh()->status);
    }

    public function test_successful_draw_round_with_odd_teams_and_double_match(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(5);
        $teamIds = collect($teams)->pluck('id')->all();
        $doubleMatchTeamId = $teamIds[4]; // Equipo 5 jugará doble

        $response = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids'    => $teamIds,
            'odd_team_id' => $doubleMatchTeamId,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status'  => true,
                'message' => 'Jornada 1 sorteada y generada exitosamente.',
                'data'    => [
                    'round'                    => 1,
                    'total_matches'            => 3,
                    'participating_teams_count'=> 5,
                    'has_double_match'         => true,
                    'double_match_team'        => [
                        'id' => $doubleMatchTeamId,
                    ],
                ],
            ]);

        // Verificar que hay 3 partidos creados en la jornada 1
        $this->assertDatabaseCount('tournament_matches', 3);

        // Verificar que el equipo con jornada doble aparece en 2 partidos
        $matches = $response->json('data.matches');
        $doubleTeamOccurrences = 0;
        foreach ($matches as $m) {
            if ($m['team_local_id'] === $doubleMatchTeamId || $m['team_visitor_id'] === $doubleMatchTeamId) {
                $doubleTeamOccurrences++;
            }
        }
        $this->assertEquals(2, $doubleTeamOccurrences);
    }

    public function test_fails_to_draw_new_round_if_current_round_is_not_concluded(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(4);
        $teamIds = collect($teams)->pluck('id')->all();

        // 1. Sortear Jornada 1
        $res1 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ])->assertStatus(200);

        $matchesJ1 = $res1->json('data.matches');
        $this->assertCount(2, $matchesJ1);

        // 2. Intentar sortear Jornada 2 con partidos pendientes en Jornada 1
        $resFail1 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ]);

        $resFail1->assertStatus(422)
            ->assertJson([
                'status'  => false,
                'message' => 'No se puede generar una nueva jornada porque la jornada actual (Jornada 1) aún no ha concluido. Todos sus partidos deben estar finalizados.',
            ]);

        // 3. Finalizar solo el primer partido de la Jornada 1
        $this->postJson("/api/matches/{$matchesJ1[0]['id']}/score", [
            'local_score'   => 1,
            'visitor_score' => 0,
        ])->assertStatus(200);

        // Aún debe fallar porque el segundo partido está pendiente
        $resFail2 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ]);

        $resFail2->assertStatus(422)
            ->assertJson([
                'status'  => false,
                'message' => 'No se puede generar una nueva jornada porque la jornada actual (Jornada 1) aún no ha concluido. Todos sus partidos deben estar finalizados.',
            ]);

        // 4. Finalizar el segundo partido de la Jornada 1
        $this->postJson("/api/matches/{$matchesJ1[1]['id']}/score", [
            'local_score'   => 2,
            'visitor_score' => 2,
        ])->assertStatus(200);

        // Ahora sí debe permitir generar la Jornada 2
        $resSuccess = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ]);

        $resSuccess->assertStatus(200)
            ->assertJson([
                'status'  => true,
                'message' => 'Jornada 2 sorteada y generada exitosamente.',
                'data'    => [
                    'round' => 2,
                ],
            ]);
    }

    public function test_consecutive_rounds_do_not_repeat_matchups(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(4);
        $teamIds = collect($teams)->pluck('id')->all();

        // Jornada 1
        $res1 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ])->assertStatus(200);
        $matchesJ1 = $res1->json('data.matches');

        // Concluir partidos de Jornada 1
        \App\Models\TournamentMatch::where('tournament_id', $this->tournament->id)
            ->where('round', 1)
            ->update(['status' => 'finished', 'local_score' => 1, 'visitor_score' => 0]);

        // Jornada 2
        $res2 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ])->assertStatus(200);
        $matchesJ2 = $res2->json('data.matches');

        // Concluir partidos de Jornada 2
        \App\Models\TournamentMatch::where('tournament_id', $this->tournament->id)
            ->where('round', 2)
            ->update(['status' => 'finished', 'local_score' => 2, 'visitor_score' => 1]);

        // Jornada 3
        $res3 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ])->assertStatus(200);
        $matchesJ3 = $res3->json('data.matches');

        // Concluir partidos de Jornada 3
        \App\Models\TournamentMatch::where('tournament_id', $this->tournament->id)
            ->where('round', 3)
            ->update(['status' => 'finished', 'local_score' => 0, 'visitor_score' => 0, 'is_draw' => true]);

        // Total partidos hasta ahora: 6 (4 equipos * 3 / 2 = 6 enfrentamientos únicos)
        $this->assertDatabaseCount('tournament_matches', 6);

        // Comprobar que ningún par de enfrentamientos se repite
        $pairsPlayed = [];
        $allMatches = array_merge($matchesJ1, $matchesJ2, $matchesJ3);
        foreach ($allMatches as $m) {
            $key = min($m['team_local_id'], $m['team_visitor_id']) . '-' . max($m['team_local_id'], $m['team_visitor_id']);
            $this->assertFalse(isset($pairsPlayed[$key]), "El enfrentamiento {$key} se repitió indebidamente.");
            $pairsPlayed[$key] = true;
        }

        // Jornada 4: Intentar sortear de nuevo cuando ya todos jugaron contra todos
        $res4 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ]);

        $res4->assertStatus(422)
            ->assertJson([
                'status' => false,
            ]);
    }

    public function test_rounds_summary_returns_correct_statistics(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(4);
        $teamIds = collect($teams)->pluck('id')->all();

        // 1. Antes de sortear: 0 jornadas
        $resEmpty = $this->getJson("/api/tournaments/{$this->tournament->id}/rounds-summary");
        $resEmpty->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'tournament_id'          => $this->tournament->id,
                    'total_rounds_generated' => 0,
                    'closed_rounds_count'    => 0,
                    'pending_rounds_count'   => 0,
                    'current_active_round'   => null,
                    'rounds'                 => [],
                ],
            ]);

        // 2. Sortear Jornada 1 (2 partidos pendientes)
        $resDraw1 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ])->assertStatus(200);

        $resSummary1 = $this->getJson("/api/tournaments/{$this->tournament->id}/rounds-summary");
        $resSummary1->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'total_rounds_generated' => 1,
                    'closed_rounds_count'    => 0,
                    'pending_rounds_count'   => 1,
                    'current_active_round'   => 1,
                    'rounds'                 => [
                        [
                            'round'            => 1,
                            'is_closed'        => false,
                            'status'           => 'pending',
                            'total_matches'    => 2,
                            'finished_matches' => 0,
                            'pending_matches'  => 2,
                        ],
                    ],
                ],
            ]);

        // 3. Finalizar los 2 partidos de la Jornada 1
        $matchesJ1 = $resDraw1->json('data.matches');
        foreach ($matchesJ1 as $m) {
            $this->postJson("/api/matches/{$m['id']}/score", [
                'local_score'   => 2,
                'visitor_score' => 1,
            ])->assertStatus(200);
        }

        // Resumen con Jornada 1 cerrada
        $resSummaryClosed1 = $this->getJson("/api/tournaments/{$this->tournament->id}/rounds-summary");
        $resSummaryClosed1->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'total_rounds_generated' => 1,
                    'closed_rounds_count'    => 1,
                    'pending_rounds_count'   => 0,
                    'current_active_round'   => 1,
                    'rounds'                 => [
                        [
                            'round'            => 1,
                            'is_closed'        => true,
                            'status'           => 'closed',
                            'total_matches'    => 2,
                            'finished_matches' => 2,
                            'pending_matches'  => 0,
                        ],
                    ],
                ],
            ]);

        // 4. Sortear Jornada 2 y finalizar solo 1 de sus 2 partidos
        $resDraw2 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $teamIds,
        ])->assertStatus(200);
        $matchesJ2 = $resDraw2->json('data.matches');

        $this->postJson("/api/matches/{$matchesJ2[0]['id']}/score", [
            'local_score'   => 0,
            'visitor_score' => 0,
        ])->assertStatus(200);

        $resSummaryMixed = $this->getJson("/api/tournaments/{$this->tournament->id}/rounds-summary");
        $resSummaryMixed->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'total_rounds_generated' => 2,
                    'closed_rounds_count'    => 1,
                    'pending_rounds_count'   => 1,
                    'current_active_round'   => 2,
                    'rounds'                 => [
                        [
                            'round'     => 1,
                            'is_closed' => true,
                            'status'    => 'closed',
                        ],
                        [
                            'round'            => 2,
                            'is_closed'        => false,
                            'status'           => 'in_progress',
                            'total_matches'    => 2,
                            'finished_matches' => 1,
                            'pending_matches'  => 1,
                        ],
                    ],
                ],
            ]);
    }

    public function test_fails_when_team_does_not_belong_to_tournament(): void
    {
        Sanctum::actingAs($this->user);
        // Crear un equipo no asociado al torneo
        $externalTeam = Team::create([
            'league_id' => $this->league->id,
            'name'      => 'Equipo Foráneo',
            'is_active' => true,
        ]);

        $response = $this->getJson("/api/tournaments/{$this->tournament->id}/rounds/{$externalTeam->id}");

        $response->assertStatus(422)
            ->assertJson([
                'status'  => false,
                'message' => 'El equipo especificado no pertenece a este torneo.',
            ]);
    }

    public function test_get_team_rounds_status_returns_played_and_pending_rounds(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(4);
        $team1 = $teams[0];
        $allTeamIds = collect($teams)->pluck('id')->all();

        // 1. Sortear Jornada 1 y finalizar sus 2 partidos
        $resJ1 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids' => $allTeamIds,
        ])->assertStatus(200);

        foreach ($resJ1->json('data.matches') as $m) {
            $this->postJson("/api/matches/{$m['id']}/score", [
                'local_score'   => 1,
                'visitor_score' => 0,
            ])->assertStatus(200);
        }

        // Consultar estado de Team 1 tras Jornada 1
        $resStatus1 = $this->getJson("/api/tournaments/{$this->tournament->id}/rounds/{$team1->id}");
        $resStatus1->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'tournament_id'                  => $this->tournament->id,
                    'team'                           => [
                        'id' => $team1->id,
                    ],
                    'tournament_closed_rounds_count' => 1,
                    'tournament_closed_rounds'       => [1],
                    'played_rounds_count'            => 1,
                    'played_rounds'                  => [1],
                    'pending_rounds_count'           => 0,
                    'pending_rounds'                 => [],
                ],
            ]);

        // 2. Sortear Jornada 2 donde Team 1 descansa (Front envía solo los otros 3 equipos con jornada doble)
        $oddTeamIds = [$teams[1]->id, $teams[2]->id, $teams[3]->id];
        $resJ2 = $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids'    => $oddTeamIds,
            'odd_team_id' => $teams[1]->id,
        ])->assertStatus(200);

        // Finalizar todos los partidos de la Jornada 2
        foreach ($resJ2->json('data.matches') as $m) {
            $this->postJson("/api/matches/{$m['id']}/score", [
                'local_score'   => 2,
                'visitor_score' => 2,
            ])->assertStatus(200);
        }

        // Consultar estado de Team 1: Torneo tiene 2 jornadas cerradas, pero Team 1 descansó en J2
        $resStatus2 = $this->getJson("/api/tournaments/{$this->tournament->id}/rounds/{$team1->id}");
        $resStatus2->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'tournament_id'                  => $this->tournament->id,
                    'team'                           => [
                        'id' => $team1->id,
                    ],
                    'tournament_closed_rounds_count' => 2,
                    'tournament_closed_rounds'       => [1, 2],
                    'played_rounds_count'            => 1,
                    'played_rounds'                  => [1],
                    'pending_rounds_count'           => 1, // Le falta la jornada 2 para empatar el calendario
                    'pending_rounds'                 => [2],
                    'rounds_detail'                  => [
                        [
                            'round'                   => 1,
                            'tournament_round_closed' => true,
                            'team_participated'       => true,
                            'team_status'             => 'played',
                        ],
                        [
                            'round'                   => 2,
                            'tournament_round_closed' => true,
                            'team_participated'       => false,
                            'team_status'             => 'rested',
                        ],
                    ],
                ],
            ]);
    }

    public function test_team_cannot_exceed_two_matches_per_round_combining_official_and_friendly(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(5);
        $doubleTeam = $teams[4];

        // Jornada 1 con 5 equipos: $doubleTeam juega 2 partidos oficiales
        $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids'    => collect($teams)->pluck('id')->all(),
            'odd_team_id' => $doubleTeam->id,
        ])->assertStatus(200);

        // Intentar agregar un amistoso al equipo que ya tiene 2 partidos oficiales en Jornada 1
        $this->postJson("/api/tournaments/{$this->tournament->id}/friendly-matches", [
            'team_local_id'   => $doubleTeam->id,
            'team_visitor_id' => $teams[0]->id,
            'round'           => 1,
        ])->assertStatus(422)
            ->assertJson(['status' => false]);

        // Un equipo con 1 partido oficial SÍ puede jugar 1 amistoso (total = 2)
        $this->postJson("/api/tournaments/{$this->tournament->id}/friendly-matches", [
            'team_local_id'   => $teams[0]->id,
            'team_visitor_id' => $teams[1]->id,
            'round'           => 1,
        ])->assertStatus(201);

        // Un segundo amistoso para ese equipo (1 oficial + 1 amistoso = 2) debe fallar
        $this->postJson("/api/tournaments/{$this->tournament->id}/friendly-matches", [
            'team_local_id'   => $teams[0]->id,
            'team_visitor_id' => $teams[2]->id,
            'round'           => 1,
        ])->assertStatus(422)
            ->assertJson(['status' => false]);
    }

    public function test_team_cannot_exceed_two_friendly_matches_in_same_round(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(4);

        $this->postJson("/api/tournaments/{$this->tournament->id}/friendly-matches", [
            'team_local_id'   => $teams[0]->id,
            'team_visitor_id' => $teams[1]->id,
            'round'           => 1,
        ])->assertStatus(201);

        $this->postJson("/api/tournaments/{$this->tournament->id}/friendly-matches", [
            'team_local_id'   => $teams[0]->id,
            'team_visitor_id' => $teams[2]->id,
            'round'           => 1,
        ])->assertStatus(201);

        $this->postJson("/api/tournaments/{$this->tournament->id}/friendly-matches", [
            'team_local_id'   => $teams[0]->id,
            'team_visitor_id' => $teams[3]->id,
            'round'           => 1,
        ])->assertStatus(422)
            ->assertJson(['status' => false]);
    }

    public function test_draw_round_fails_if_existing_friendlies_would_exceed_two_matches(): void
    {
        Sanctum::actingAs($this->user);
        $teams = $this->createTeams(3);

        // $teams[0] ya tiene 1 amistoso en Jornada 1
        $this->postJson("/api/tournaments/{$this->tournament->id}/friendly-matches", [
            'team_local_id'   => $teams[0]->id,
            'team_visitor_id' => $teams[1]->id,
            'round'           => 1,
        ])->assertStatus(201);

        // Intentar sortear Jornada 1 con $teams[0] como equipo doble (1 amistoso + 2 oficiales = 3) debe fallar
        $this->postJson("/api/tournaments/{$this->tournament->id}/draw-round", [
            'team_ids'    => collect($teams)->pluck('id')->all(),
            'odd_team_id' => $teams[0]->id,
        ])->assertStatus(422)
            ->assertJson(['status' => false]);
    }
}
