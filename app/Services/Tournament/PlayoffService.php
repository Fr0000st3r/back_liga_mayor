<?php

namespace App\Services\Tournament;

use App\Models\Stage;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PlayoffService
{
    public function __construct(
        private readonly StandingsService $standingsService,
        private readonly FixtureService $fixtureService,
    ) {}

    /**
     * Alias retrocompatible para avanzar la liguilla.
     */
    public function generatePlayoffs(int $tournamentId, User $user): array
    {
        return $this->advancePlayoffs($tournamentId, $user);
    }

    /**
     * Motor dinámico de avance de Liguilla:
     * - Si está en Fase Regular -> Genera la primera ronda de Liguilla (Octavos, Cuartos o Semis según clasificados).
     * - Si está en una ronda de Liguilla (Octavos, Cuartos, Semis) -> Resuelve series por marcador global y genera la siguiente ronda con re-sembrado.
     * - Si está en la Final -> Resuelve la final, corona al Campeón y cambia el torneo a 'finished' / 'Finalizado'.
     *
     * @param  int  $tournamentId
     * @param  User $user
     * @return array
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function advancePlayoffs(int $tournamentId, User $user): array
    {
        $tournament = Tournament::with(['league', 'category', 'tournamentType', 'currentStage', 'teams'])->findOrFail($tournamentId);

        // Validación de permisos
        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para gestionar la liguilla de este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        if (! $tournament->has_playoffs) {
            throw new InvalidArgumentException('Este torneo no está configurado para tener fase de Liguilla/Playoffs.');
        }

        if (in_array($tournament->status, ['finished', 'cancelled'], true)) {
            throw new InvalidArgumentException('El torneo ya ha concluido o se encuentra cancelado.');
        }

        $currentStage = $tournament->currentStage;
        $currentStageName = $currentStage?->name ?? '';

        // Caso 1: Torneo en Fase Regular -> Iniciar primera ronda de Liguilla
        if (stripos($currentStageName, 'Fase Regular') !== false || empty($currentStageName)) {
            return $this->startPlayoffsFromRegularPhase($tournament, $user);
        }

        // Caso 2: Torneo en Gran Final -> Resolver y coronar al Campeón
        if ($this->isFinalStage($currentStageName)) {
            return $this->resolveFinalStage($tournament, $currentStage, $user);
        }

        // Caso 3: Torneo en ronda intermedia (Octavos, Cuartos, Semifinales) -> Resolver y avanzar a la siguiente etapa
        return $this->advanceIntermediatePlayoffStage($tournament, $currentStage, $user);
    }

    /**
     * Inicia la primera ronda de liguilla desde la Fase Regular.
     */
    private function startPlayoffsFromRegularPhase(Tournament $tournament, User $user): array
    {
        $playoffTeamsCount = (int) ($tournament->playoff_teams_count ?? 0);
        if ($playoffTeamsCount < 2 || ($playoffTeamsCount & ($playoffTeamsCount - 1)) !== 0) {
            throw new InvalidArgumentException("La cantidad de equipos para liguilla debe ser potencia de 2 (2, 4, 8 o 16). Configurado: {$playoffTeamsCount}.");
        }

        // Validar que la Fase Regular esté completamente concluida:
        // 1) Sin partidos pendientes, 2) Todos contra todos completos, 3) Misma cantidad de partidos jugados por equipo
        $regularStatus = $this->fixtureService->evaluateRegularPhaseProgress($tournament);

        if ($regularStatus['pending_matches'] > 0) {
            throw new InvalidArgumentException("Aún existen {$regularStatus['pending_matches']} partidos pendientes en la Fase Regular. Deben capturarse todos los marcadores antes de iniciar la Liguilla.");
        }

        if (! $regularStatus['all_pairs_completed']) {
            $requiredLabel = $tournament->has_return_leg ? '2 veces (Ida y Vuelta)' : '1 vez';
            throw new InvalidArgumentException("Aún no se han completado todos los enfrentamientos requeridos de la Fase Regular. Cada equipo debe enfrentar a todos los demás al menos {$requiredLabel} antes de iniciar la Liguilla.");
        }

        if (! $regularStatus['all_teams_equal_matches']) {
            throw new InvalidArgumentException('Todos los equipos activos deben tener la misma cantidad de partidos jugados en la Fase Regular antes de iniciar la Liguilla.');
        }

        // Determinar la etapa inicial según los clasificados
        $stageTarget = match ($playoffTeamsCount) {
            2       => 'Final',
            4       => 'Semifinales',
            8       => 'Cuartos',
            16      => 'Octavos',
            default => 'Semifinales',
        };

        $playoffStage = $this->findStageByKeyword($tournament->tournament_type_id, $stageTarget);

        // Obtener clasificados ordenados de la tabla de posiciones
        $standingsData = $this->standingsService->getStandings($tournament->id, $user);
        $qualifiedTeams = array_slice($standingsData['standings'], 0, $playoffTeamsCount);

        if (count($qualifiedTeams) < $playoffTeamsCount) {
            throw new InvalidArgumentException("No hay suficientes equipos inscritos para completar los {$playoffTeamsCount} clasificados.");
        }

        return DB::transaction(function () use ($tournament, $playoffStage, $qualifiedTeams, $playoffTeamsCount): array {
            // Eliminar partidos previos de esta etapa si existieran por regeneración
            TournamentMatch::where('tournament_id', $tournament->id)
                ->where('stage_id', $playoffStage->id)
                ->delete();

            $lastRound = (int) ($tournament->matches()->max('round') ?? 0);
            $idaRound = $lastRound + 1;
            $vueltaRound = $lastRound + 2;

            $matchesToInsert = [];
            $hasReturnLeg = (bool) $tournament->playoff_has_return_leg;
            $pairsCount = (int) ($playoffTeamsCount / 2);

            for ($i = 0; $i < $pairsCount; $i++) {
                $topSeed = $qualifiedTeams[$i];
                $bottomSeed = $qualifiedTeams[$playoffTeamsCount - 1 - $i];

                if ($hasReturnLeg) {
                    // Ida: Peor clasificado local
                    $matchesToInsert[] = [
                        'league_id'        => $tournament->league_id,
                        'tournament_id'    => $tournament->id,
                        'stage_id'         => $playoffStage->id,
                        'round'            => $idaRound,
                        'team_local_id'    => $bottomSeed['team_id'],
                        'team_visitor_id'  => $topSeed['team_id'],
                        'local_score'      => null,
                        'visitor_score'    => null,
                        'winner_team_id'   => null,
                        'is_draw'          => false,
                        'venue_id'         => null,
                        'match_date'       => null,
                        'status'           => 'pending',
                        'created_at'       => now(),
                        'updated_at'       => now(),
                    ];

                    // Vuelta: Mejor clasificado local (cierra en casa)
                    $matchesToInsert[] = [
                        'league_id'        => $tournament->league_id,
                        'tournament_id'    => $tournament->id,
                        'stage_id'         => $playoffStage->id,
                        'round'            => $vueltaRound,
                        'team_local_id'    => $topSeed['team_id'],
                        'team_visitor_id'  => $bottomSeed['team_id'],
                        'local_score'      => null,
                        'visitor_score'    => null,
                        'winner_team_id'   => null,
                        'is_draw'          => false,
                        'venue_id'         => null,
                        'match_date'       => null,
                        'status'           => 'pending',
                        'created_at'       => now(),
                        'updated_at'       => now(),
                    ];
                } else {
                    // Partido único
                    $matchesToInsert[] = [
                        'league_id'        => $tournament->league_id,
                        'tournament_id'    => $tournament->id,
                        'stage_id'         => $playoffStage->id,
                        'round'            => $idaRound,
                        'team_local_id'    => $topSeed['team_id'],
                        'team_visitor_id'  => $bottomSeed['team_id'],
                        'local_score'      => null,
                        'visitor_score'    => null,
                        'winner_team_id'   => null,
                        'is_draw'          => false,
                        'venue_id'         => null,
                        'match_date'       => null,
                        'status'           => 'pending',
                        'created_at'       => now(),
                        'updated_at'       => now(),
                    ];
                }
            }

            TournamentMatch::insert($matchesToInsert);

            $tournament->update([
                'current_stage_id' => $playoffStage->id,
            ]);

            $createdMatches = TournamentMatch::with(['localTeam', 'visitorTeam', 'stage'])
                ->where('tournament_id', $tournament->id)
                ->where('stage_id', $playoffStage->id)
                ->orderBy('round')
                ->orderBy('id')
                ->get();

            return [
                'action'        => 'playoffs_started',
                'tournament'    => $tournament->load(['league', 'category', 'tournamentType', 'currentStage']),
                'stage'         => $playoffStage,
                'total_matches' => count($matchesToInsert),
                'matches'       => $createdMatches,
            ];
        });
    }

    /**
     * Resuelve una ronda intermedia (Octavos, Cuartos, Semifinales) y genera la siguiente etapa.
     */
    private function advanceIntermediatePlayoffStage(Tournament $tournament, Stage $currentStage, User $user): array
    {
        // Validar que todos los partidos de la etapa actual estén finalizados
        $pendingMatches = TournamentMatch::where('tournament_id', $tournament->id)
            ->where('stage_id', $currentStage->id)
            ->where('status', '!=', 'finished')
            ->count();

        if ($pendingMatches > 0) {
            throw new InvalidArgumentException("Aún existen {$pendingMatches} partidos pendientes en {$currentStage->name}. Deben registrarse todos los marcadores antes de avanzar de ronda.");
        }

        // Obtener el ranking de la Fase Regular para desempate
        $standingsData = $this->standingsService->getStandings($tournament->id, $user);
        $regularRankMap = [];
        foreach ($standingsData['standings'] as $teamRow) {
            $regularRankMap[$teamRow['team_id']] = $teamRow['position'];
        }

        // Resolver series de la etapa actual
        $stageMatches = TournamentMatch::with(['localTeam', 'visitorTeam'])
            ->where('tournament_id', $tournament->id)
            ->where('stage_id', $currentStage->id)
            ->get();

        $seriesResults = $this->calculateSeriesWinners($stageMatches, $regularRankMap);
        $winningTeamIds = array_column($seriesResults, 'winner_team_id');

        // Determinar la siguiente etapa
        $nextStageTarget = match (true) {
            stripos($currentStage->name, 'Octavos') !== false     => 'Cuartos',
            stripos($currentStage->name, 'Cuartos') !== false     => 'Semifinales',
            stripos($currentStage->name, 'Semifinales') !== false => 'Final',
            default                                               => 'Final',
        };

        $nextStage = $this->findStageByKeyword($tournament->tournament_type_id, $nextStageTarget);

        // Re-sembrado: Ordenar a los ganadores según su posición original en la Fase Regular
        usort($winningTeamIds, function ($a, $b) use ($regularRankMap) {
            return ($regularRankMap[$a] ?? 999) <=> ($regularRankMap[$b] ?? 999);
        });

        return DB::transaction(function () use ($tournament, $currentStage, $nextStage, $seriesResults, $winningTeamIds): array {
            // Eliminar partidos previos de la siguiente etapa si existieran por regeneración
            TournamentMatch::where('tournament_id', $tournament->id)
                ->where('stage_id', $nextStage->id)
                ->delete();

            $lastRound = (int) ($tournament->matches()->max('round') ?? 0);
            $idaRound = $lastRound + 1;
            $vueltaRound = $lastRound + 2;

            $matchesToInsert = [];
            $hasReturnLeg = (bool) $tournament->playoff_has_return_leg;
            $winnersCount = count($winningTeamIds);
            $pairsCount = (int) ($winnersCount / 2);

            for ($i = 0; $i < $pairsCount; $i++) {
                $topSeedId = $winningTeamIds[$i];
                $bottomSeedId = $winningTeamIds[$winnersCount - 1 - $i];

                if ($hasReturnLeg) {
                    // Ida: Peor clasificado local
                    $matchesToInsert[] = [
                        'league_id'        => $tournament->league_id,
                        'tournament_id'    => $tournament->id,
                        'stage_id'         => $nextStage->id,
                        'round'            => $idaRound,
                        'team_local_id'    => $bottomSeedId,
                        'team_visitor_id'  => $topSeedId,
                        'local_score'      => null,
                        'visitor_score'    => null,
                        'winner_team_id'   => null,
                        'is_draw'          => false,
                        'venue_id'         => null,
                        'match_date'       => null,
                        'status'           => 'pending',
                        'created_at'       => now(),
                        'updated_at'       => now(),
                    ];

                    // Vuelta: Mejor clasificado local (cierra en casa)
                    $matchesToInsert[] = [
                        'league_id'        => $tournament->league_id,
                        'tournament_id'    => $tournament->id,
                        'stage_id'         => $nextStage->id,
                        'round'            => $vueltaRound,
                        'team_local_id'    => $topSeedId,
                        'team_visitor_id'  => $bottomSeedId,
                        'local_score'      => null,
                        'visitor_score'    => null,
                        'winner_team_id'   => null,
                        'is_draw'          => false,
                        'venue_id'         => null,
                        'match_date'       => null,
                        'status'           => 'pending',
                        'created_at'       => now(),
                        'updated_at'       => now(),
                    ];
                } else {
                    // Partido único
                    $matchesToInsert[] = [
                        'league_id'        => $tournament->league_id,
                        'tournament_id'    => $tournament->id,
                        'stage_id'         => $nextStage->id,
                        'round'            => $idaRound,
                        'team_local_id'    => $topSeedId,
                        'team_visitor_id'  => $bottomSeedId,
                        'local_score'      => null,
                        'visitor_score'    => null,
                        'winner_team_id'   => null,
                        'is_draw'          => false,
                        'venue_id'         => null,
                        'match_date'       => null,
                        'status'           => 'pending',
                        'created_at'       => now(),
                        'updated_at'       => now(),
                    ];
                }
            }

            TournamentMatch::insert($matchesToInsert);

            $tournament->update([
                'current_stage_id' => $nextStage->id,
            ]);

            $createdMatches = TournamentMatch::with(['localTeam', 'visitorTeam', 'stage'])
                ->where('tournament_id', $tournament->id)
                ->where('stage_id', $nextStage->id)
                ->orderBy('round')
                ->orderBy('id')
                ->get();

            return [
                'action'           => 'stage_advanced',
                'completed_stage'  => $currentStage,
                'resolved_series'  => $seriesResults,
                'next_stage'       => $nextStage,
                'total_matches'    => count($matchesToInsert),
                'matches'          => $createdMatches,
                'tournament'       => $tournament->load(['league', 'category', 'tournamentType', 'currentStage']),
            ];
        });
    }

    /**
     * Resuelve la Gran Final, determina Campeón y finaliza el torneo.
     */
    private function resolveFinalStage(Tournament $tournament, Stage $currentStage, User $user): array
    {
        $pendingMatches = TournamentMatch::where('tournament_id', $tournament->id)
            ->where('stage_id', $currentStage->id)
            ->where('status', '!=', 'finished')
            ->count();

        if ($pendingMatches > 0) {
            throw new InvalidArgumentException("Aún no concluye la Gran Final. Quedan {$pendingMatches} partidos por registrar marcador.");
        }

        $standingsData = $this->standingsService->getStandings($tournament->id, $user);
        $regularRankMap = [];
        foreach ($standingsData['standings'] as $teamRow) {
            $regularRankMap[$teamRow['team_id']] = $teamRow['position'];
        }

        $finalMatches = TournamentMatch::with(['localTeam', 'visitorTeam'])
            ->where('tournament_id', $tournament->id)
            ->where('stage_id', $currentStage->id)
            ->get();

        $seriesResults = $this->calculateSeriesWinners($finalMatches, $regularRankMap);
        $finalSeries = $seriesResults[0] ?? null;

        if (! $finalSeries) {
            throw new InvalidArgumentException('No se encontraron partidos de la Gran Final para resolver el torneo.');
        }

        $championId = $finalSeries['winner_team_id'];
        $runnerUpId = ($finalSeries['team_a']['id'] === $championId)
            ? $finalSeries['team_b']['id']
            : $finalSeries['team_a']['id'];

        $championTeam = Team::find($championId);
        $runnerUpTeam = Team::find($runnerUpId);

        // Buscar etapa 'Finalizado'
        $finishedStage = $this->findStageByKeyword($tournament->tournament_type_id, 'Finalizado');

        $tournament->update([
            'status'           => 'finished',
            'current_stage_id' => $finishedStage->id,
        ]);

        return [
            'action'          => 'tournament_finished',
            'champion'        => $championTeam,
            'runner_up'       => $runnerUpTeam,
            'final_series'    => $finalSeries,
            'completed_stage' => $currentStage,
            'tournament'      => $tournament->load(['league', 'category', 'tournamentType', 'currentStage']),
        ];
    }

    /**
     * Agrupa partidos de una etapa por parejas de equipos y calcula el Marcador Global y Ganador.
     *
     * @param  Collection<int, TournamentMatch> $matches
     * @param  array<int, int> $regularRankMap
     * @return array<int, array>
     */
    private function calculateSeriesWinners(Collection $matches, array $regularRankMap): array
    {
        $seriesMap = [];

        foreach ($matches as $match) {
            $t1 = $match->team_local_id;
            $t2 = $match->team_visitor_id;
            $min = min($t1, $t2);
            $max = max($t1, $t2);
            $seriesKey = "{$min}-{$max}";

            if (! isset($seriesMap[$seriesKey])) {
                $teamMin = ($t1 === $min) ? $match->localTeam : $match->visitorTeam;
                $teamMax = ($t1 === $max) ? $match->localTeam : $match->visitorTeam;

                $seriesMap[$seriesKey] = [
                    'team_a' => [
                        'id'           => $teamMin->id,
                        'name'         => $teamMin->name,
                        'regular_rank' => $regularRankMap[$teamMin->id] ?? 999,
                        'goals'        => 0,
                    ],
                    'team_b' => [
                        'id'           => $teamMax->id,
                        'name'         => $teamMax->name,
                        'regular_rank' => $regularRankMap[$teamMax->id] ?? 999,
                        'goals'        => 0,
                    ],
                    'matches_count' => 0,
                ];
            }

            if ($match->team_local_id === $seriesMap[$seriesKey]['team_a']['id']) {
                $seriesMap[$seriesKey]['team_a']['goals'] += (int) $match->local_score;
                $seriesMap[$seriesKey]['team_b']['goals'] += (int) $match->visitor_score;
            } else {
                $seriesMap[$seriesKey]['team_b']['goals'] += (int) $match->local_score;
                $seriesMap[$seriesKey]['team_a']['goals'] += (int) $match->visitor_score;
            }

            $seriesMap[$seriesKey]['matches_count']++;
        }

        $results = [];
        foreach ($seriesMap as $series) {
            $teamA = $series['team_a'];
            $teamB = $series['team_b'];
            $goalsA = $teamA['goals'];
            $goalsB = $teamB['goals'];

            $winnerId = null;
            $winnerName = null;
            $tiebreakerApplied = false;

            if ($goalsA > $goalsB) {
                $winnerId = $teamA['id'];
                $winnerName = $teamA['name'];
            } elseif ($goalsB > $goalsA) {
                $winnerId = $teamB['id'];
                $winnerName = $teamB['name'];
            } else {
                // Empate Global -> Ventaja Deportiva (Mejor posición en Fase Regular)
                $tiebreakerApplied = true;
                if ($teamA['regular_rank'] < $teamB['regular_rank']) {
                    $winnerId = $teamA['id'];
                    $winnerName = $teamA['name'];
                } else {
                    $winnerId = $teamB['id'];
                    $winnerName = $teamB['name'];
                }
            }

            $results[] = [
                'team_a'             => $teamA,
                'team_b'             => $teamB,
                'aggregate_score'    => "{$teamA['name']} {$goalsA} - {$goalsB} {$teamB['name']}",
                'winner_team_id'     => $winnerId,
                'winner_team_name'   => $winnerName,
                'tiebreaker_applied' => $tiebreakerApplied,
                'tiebreaker_reason'  => $tiebreakerApplied ? 'Mejor posición en Tabla General (Ventaja Deportiva)' : null,
            ];
        }

        return $results;
    }

    /**
     * Busca una etapa por palabra clave de manera estricta.
     */
    private function findStageByKeyword(int $typeId, string $target): Stage
    {
        return match ($target) {
            'Octavos'     => Stage::where('tournament_type_id', $typeId)->where('name', 'like', '%Octavos%')->firstOrFail(),
            'Cuartos'     => Stage::where('tournament_type_id', $typeId)->where('name', 'like', '%Cuartos%')->firstOrFail(),
            'Semifinales' => Stage::where('tournament_type_id', $typeId)->where('name', 'like', '%Semifinal%')->firstOrFail(),
            'Final'       => Stage::where('tournament_type_id', $typeId)
                ->where(function ($q) {
                    $q->where('name', 'like', '%Liguilla - Final%')
                      ->orWhere('name', '=', 'Final');
                })->firstOrFail(),
            'Finalizado'  => Stage::where('tournament_type_id', $typeId)->where('name', 'like', '%Finalizado%')->firstOrFail(),
            default       => Stage::where('tournament_type_id', $typeId)->where('name', 'like', "%{$target}%")->firstOrFail(),
        };
    }

    /**
     * Determina si la etapa actual es la Gran Final.
     */
    private function isFinalStage(string $stageName): bool
    {
        return (stripos($stageName, 'Final') !== false
            && stripos($stageName, 'Octavos') === false
            && stripos($stageName, 'Cuartos') === false
            && stripos($stageName, 'Semifinal') === false
            && stripos($stageName, 'Finalizado') === false);
    }
}
