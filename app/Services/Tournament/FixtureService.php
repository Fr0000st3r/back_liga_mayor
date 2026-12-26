<?php

namespace App\Services\Tournament;

use App\Models\Stage;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentRoundDraw;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FixtureService
{
    /**
     * Genera el rol de juegos (fixture) de Todos contra Todos (Round Robin) para un torneo.
     *
     * @param  int  $tournamentId
     * @param  User $user
     * @param  bool $allowDoubleMatch
     * @return array{
     *     tournament: Tournament,
     *     total_rounds: int,
     *     total_matches: int,
     *     matches: Collection<int, TournamentMatch>
     * }
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function generateRoundRobinFixture(int $tournamentId, User $user, bool $allowDoubleMatch = false): array
    {
        $tournament = Tournament::with(['league', 'teams'])->findOrFail($tournamentId);

        // Validación de permisos
        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para generar el rol de juegos de este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        $teamIds = $tournament->teams->pluck('id')->values()->all();
        $teamCount = count($teamIds);

        if ($teamCount < 2) {
            throw new InvalidArgumentException('El torneo debe tener al menos 2 equipos inscritos para generar el rol de juegos.');
        }

        return DB::transaction(function () use ($tournament, $teamIds, $teamCount): array {
            // Busca la etapa 'Fase Regular'
            $regularStageId = Stage::where('tournament_type_id', $tournament->tournament_type_id)
                ->where('name', 'like', '%Fase Regular%')
                ->value('id');

            $roundsData = $this->buildRoundRobinRounds($teamIds, (bool) $tournament->has_return_leg);

            $matchesToInsert = [];
            foreach ($roundsData as $roundNumber => $pairings) {
                foreach ($pairings as $pair) {
                    $matchesToInsert[] = [
                        'league_id'        => $tournament->league_id,
                        'tournament_id'    => $tournament->id,
                        'stage_id'         => $regularStageId,
                        'round'            => $roundNumber,
                        'team_local_id'    => $pair['local'],
                        'team_visitor_id'  => $pair['visitor'],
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

            // Inserción masiva de partidos
            TournamentMatch::insert($matchesToInsert);

            // Actualiza el torneo a 'in_progress' y asigna la etapa
            $tournament->update([
                'status'           => 'in_progress',
                'current_stage_id' => $regularStageId ?? $tournament->current_stage_id,
            ]);

            $createdMatches = TournamentMatch::with(['localTeam', 'visitorTeam'])
                ->where('tournament_id', $tournament->id)
                ->orderBy('round')
                ->orderBy('id')
                ->get();

            return [
                'tournament'    => $tournament->load(['league', 'category', 'tournamentType', 'currentStage']),
                'total_rounds'  => count($roundsData),
                'total_matches' => count($matchesToInsert),
                'matches'       => $createdMatches,
            ];
        });
    }

    /**
     * Algoritmo de Rotación Berger / Circle Method para Round Robin.
     *
     * @param  array<int> $teams
     * @param  bool $hasReturnLeg
     * @return array<int, array<int, array{local: int, visitor: int}>>
     */
    private function buildRoundRobinRounds(array $teams, bool $hasReturnLeg): array
    {
        $teamCount = count($teams);
        $hasDummy = false;

        // Si la cantidad de equipos es impar, añadimos un comodín (null)
        if ($teamCount % 2 !== 0) {
            $teams[] = null;
            $teamCount++;
            $hasDummy = true;
        }

        $totalRounds = $teamCount - 1;
        $matchesPerRound = (int) ($teamCount / 2);
        $firstLegRounds = [];

        for ($round = 1; $round <= $totalRounds; $round++) {
            $roundPairings = [];

            for ($i = 0; $i < $matchesPerRound; $i++) {
                $teamA = $teams[$i];
                $teamB = $teams[$teamCount - 1 - $i];

                // Si alguno es el comodín (descanso), no se crea partido
                if ($teamA === null || $teamB === null) {
                    continue;
                }

                // Balanceo de localía alternada
                if ($round % 2 === 1) {
                    $roundPairings[] = ($i === 0)
                        ? ['local' => $teamA, 'visitor' => $teamB]
                        : ['local' => $teamB, 'visitor' => $teamA];
                } else {
                    $roundPairings[] = ($i === 0)
                        ? ['local' => $teamB, 'visitor' => $teamA]
                        : ['local' => $teamA, 'visitor' => $teamB];
                }
            }

            $firstLegRounds[$round] = $roundPairings;

            // Rotación circular: dejamos fijo el índice 0 y rotamos el resto
            $fixed = array_shift($teams);
            $last = array_pop($teams);
            array_unshift($teams, $last);
            array_unshift($teams, $fixed);
        }

        if (! $hasReturnLeg) {
            return $firstLegRounds;
        }

        // Si es Ida y Vuelta, se duplican las jornadas invirtiendo la localía
        $allRounds = $firstLegRounds;
        $returnRoundNumber = $totalRounds + 1;

        foreach ($firstLegRounds as $roundNumber => $pairings) {
            $returnPairings = [];
            foreach ($pairings as $pair) {
                $returnPairings[] = [
                    'local'   => $pair['visitor'],
                    'visitor' => $pair['local'],
                ];
            }
            $allRounds[$returnRoundNumber] = $returnPairings;
            $returnRoundNumber++;
        }

        return $allRounds;
    }

    /**
     * Obtiene los partidos de un torneo organizados por jornada.
     *
     * @param  int      $tournamentId
     * @param  User     $user
     * @param  int|null $teamId
     * @return Collection<int, TournamentMatch>
     * @throws AuthorizationException
     */
    public function getTournamentMatches(int $tournamentId, User $user, ?int $teamId = null): Collection
    {
        $tournament = Tournament::with('league')->findOrFail($tournamentId);

        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar los partidos de este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        $query = TournamentMatch::with(['localTeam', 'visitorTeam', 'winnerTeam', 'venue'])
            ->where('tournament_id', $tournamentId);

        if ($teamId !== null) {
            $query->where(fn ($q) => $q->where('team_local_id', $teamId)->orWhere('team_visitor_id', $teamId));
        }

        return $query
            ->orderBy('round')
            ->orderBy('id')
            ->get();
    }

    /**
     * Obtiene el resumen del estado de las jornadas de un torneo (jornadas cerradas, pendientes y activa).
     *
     * @param  int  $tournamentId
     * @param  User $user
     * @return array
     * @throws AuthorizationException
     */
    public function getRoundsSummary(int $tournamentId, User $user): array
    {
        $tournament = Tournament::with('league')->findOrFail($tournamentId);

        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar las jornadas de este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        $matches = TournamentMatch::where('tournament_id', $tournamentId)
            ->orderBy('round')
            ->get();

        $grouped = $matches->groupBy('round');

        $roundsData = [];
        $closedCount = 0;
        $pendingCount = 0;
        $currentActiveRound = null;

        foreach ($grouped as $roundNum => $roundMatches) {
            $round = (int) $roundNum;
            $officialMatches = $roundMatches->where('is_friendly', false);
            $friendlyMatches = $roundMatches->where('is_friendly', true);
            $totalMatches = $officialMatches->count();
            $finishedMatches = $officialMatches->where('status', 'finished')->count();
            $pendingMatches = $totalMatches - $finishedMatches;
            $pendingFriendlyMatches = $friendlyMatches->where('status', '!=', 'finished')->count();
            $isClosed = ($totalMatches > 0 && $finishedMatches === $totalMatches) || ($totalMatches === 0 && $friendlyMatches->isNotEmpty());

            if ($isClosed) {
                $closedCount++;
                $status = 'closed';
            } else {
                $pendingCount++;
                $status = ($finishedMatches > 0) ? 'in_progress' : 'pending';
                if ($currentActiveRound === null) {
                    $currentActiveRound = $round;
                }
            }

            $roundsData[] = [
                'round'                    => $round,
                'is_closed'                => $isClosed,
                'status'                   => $status,
                'total_matches'            => $roundMatches->count(),
                'finished_matches'         => $finishedMatches,
                'pending_matches'          => $pendingMatches,
                'pending_friendly_matches' => $pendingFriendlyMatches,
            ];
        }

        $totalRounds = count(array_filter($roundsData, fn ($r) => $r['pending_matches'] + $r['finished_matches'] > 0));
        if ($currentActiveRound === null && count($roundsData) > 0) {
            $currentActiveRound = $roundsData[count($roundsData) - 1]['round'];
        }

        $regularStatus = $this->evaluateRegularPhaseProgress($tournament);

        return [
            'tournament_id'           => $tournament->id,
            'total_rounds_generated'  => $totalRounds,
            'expected_rounds'         => $regularStatus['expected_rounds'],
            'closed_rounds_count'     => $closedCount,
            'pending_rounds_count'    => $pendingCount,
            'current_active_round'    => $currentActiveRound,
            'is_regular_finished'     => $regularStatus['is_regular_finished'],
            'all_pairs_completed'     => $regularStatus['all_pairs_completed'],
            'all_teams_equal_matches' => $regularStatus['all_teams_equal_matches'],
            'rounds'                  => $roundsData,
        ];
    }

    /**
     * Evalúa dinámicamente el progreso de la Fase Regular de un torneo:
     * - Calcula las jornadas requeridas según equipos activos inscritos y modalidad (1 vuelta o ida y vuelta).
     * - Verifica que no haya partidos pendientes en Fase Regular.
     * - Verifica que todos los equipos activos se hayan enfrentado al menos 1 vez (o 2 si es ida y vuelta).
     * - Verifica que todos los equipos activos tengan la misma cantidad de partidos jugados.
     *
     * @param  Tournament $tournament
     * @return array{
     *     expected_rounds: int,
     *     pending_matches: int,
     *     all_pairs_completed: bool,
     *     all_teams_equal_matches: bool,
     *     is_regular_finished: bool
     * }
     */
    public function evaluateRegularPhaseProgress(Tournament $tournament): array
    {
        $activeTeamIds = $tournament->teams()
            ->wherePivot('is_active', true)
            ->pluck('teams.id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $teamCount = count($activeTeamIds);
        $legs = $tournament->has_return_leg ? 2 : 1;
        $isKnockout = ((int) $tournament->tournament_type_id === 1);

        if ($teamCount < 2) {
            $expectedRounds = 0;
        } elseif ($isKnockout) {
            $expectedRounds = (int) ceil(log($teamCount, 2)) * $legs;
        } else {
            $expectedRounds = ($teamCount % 2 === 0 ? $teamCount - 1 : $teamCount) * $legs;
        }

        $regularStageId = Stage::where('tournament_type_id', $tournament->tournament_type_id)
            ->where('name', 'like', '%Fase Regular%')
            ->value('id');

        $regularMatchesQuery = TournamentMatch::where('tournament_id', $tournament->id)
            ->where('is_friendly', false);
        if ($regularStageId) {
            $regularMatchesQuery->where(function ($query) use ($regularStageId) {
                $query->where('stage_id', $regularStageId)
                    ->orWhereNull('stage_id');
            });
        }

        $regularMatches = $regularMatchesQuery->get();
        $pendingMatches = $regularMatches->where('status', '!=', 'finished')->count();
        $finishedMatches = $regularMatches->where('status', 'finished');

        if ($isKnockout) {
            $isFinished = $regularMatches->isNotEmpty() && $pendingMatches === 0;

            return [
                'expected_rounds'         => $expectedRounds,
                'pending_matches'         => $pendingMatches,
                'all_pairs_completed'     => $isFinished,
                'all_teams_equal_matches' => $isFinished,
                'is_regular_finished'     => $isFinished,
            ];
        }

        $matchesPlayed = array_fill_keys($activeTeamIds, 0);
        $faceoffCounts = [];

        foreach ($finishedMatches as $match) {
            $localId = (int) $match->team_local_id;
            $visitorId = (int) $match->team_visitor_id;

            if (isset($matchesPlayed[$localId])) {
                $matchesPlayed[$localId]++;
            }
            if (isset($matchesPlayed[$visitorId])) {
                $matchesPlayed[$visitorId]++;
            }

            $key = min($localId, $visitorId) . '-' . max($localId, $visitorId);
            $faceoffCounts[$key] = ($faceoffCounts[$key] ?? 0) + 1;
        }

        $allPairsCompleted = $teamCount >= 2;
        if ($allPairsCompleted) {
            for ($i = 0; $i < $teamCount; $i++) {
                for ($j = $i + 1; $j < $teamCount; $j++) {
                    $a = $activeTeamIds[$i];
                    $b = $activeTeamIds[$j];
                    $key = min($a, $b) . '-' . max($a, $b);

                    if (($faceoffCounts[$key] ?? 0) < $legs) {
                        $allPairsCompleted = false;
                        break 2;
                    }
                }
            }
        }

        $allTeamsEqualMatches = false;
        if ($teamCount >= 2 && ! empty($matchesPlayed)) {
            $minPlayed = min($matchesPlayed);
            $maxPlayed = max($matchesPlayed);
            $allTeamsEqualMatches = ($minPlayed > 0 && $minPlayed === $maxPlayed);
        }

        $isRegularFinished = $teamCount >= 2
            && $regularMatches->isNotEmpty()
            && $pendingMatches === 0
            && $allPairsCompleted
            && $allTeamsEqualMatches;

        return [
            'expected_rounds'         => $expectedRounds,
            'pending_matches'         => $pendingMatches,
            'all_pairs_completed'     => $allPairsCompleted,
            'all_teams_equal_matches' => $allTeamsEqualMatches,
            'is_regular_finished'     => $isRegularFinished,
        ];
    }

    /**
     * Obtiene el estado de jornadas y partidos de un equipo específico en el torneo,
     * comparando con las jornadas finalizadas/cerradas del torneo.
     *
     * @param  int  $tournamentId
     * @param  int  $teamId
     * @param  User $user
     * @return array
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function getTeamRoundsStatus(int $tournamentId, int $teamId, User $user): array
    {
        $tournament = Tournament::with('league')->findOrFail($tournamentId);

        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        // Validar que el equipo pertenezca al torneo
        $team = $tournament->teams()->where('teams.id', $teamId)->first();
        if (! $team) {
            throw new InvalidArgumentException('El equipo especificado no pertenece a este torneo.');
        }

        // Todos los partidos del torneo agrupados por jornada
        $allMatches = TournamentMatch::where('tournament_id', $tournamentId)
            ->orderBy('round')
            ->get();

        $tournamentRoundsGrouped = $allMatches->groupBy('round');

        // Determinar jornadas finalizadas/cerradas en el torneo
        $tournamentClosedRounds = [];
        $tournamentPendingRounds = [];

        foreach ($tournamentRoundsGrouped as $roundNum => $rMatches) {
            $round = (int) $roundNum;
            $allFinished = ($rMatches->count() > 0 && $rMatches->where('status', 'finished')->count() === $rMatches->count());
            if ($allFinished) {
                $tournamentClosedRounds[] = $round;
            } else {
                $tournamentPendingRounds[] = $round;
            }
        }

        // Partidos del equipo específico
        $teamMatches = $allMatches->filter(function ($m) use ($teamId) {
            return (int) $m->team_local_id === $teamId || (int) $m->team_visitor_id === $teamId;
        });

        $teamMatchesGrouped = $teamMatches->groupBy('round');

        $playedRounds = [];
        $pendingRounds = [];
        $roundsDetail = [];

        foreach ($tournamentRoundsGrouped as $roundNum => $rMatches) {
            $round = (int) $roundNum;
            $isTournamentRoundClosed = in_array($round, $tournamentClosedRounds, true);

            $tMatchesInRound = $teamMatchesGrouped->get($round, collect());
            $matchesCount = $tMatchesInRound->count();
            $finishedCount = $tMatchesInRound->where('status', 'finished')->count();

            if ($matchesCount > 0) {
                if ($finishedCount === $matchesCount) {
                    $teamStatus = 'played';
                    $playedRounds[] = $round;
                } else {
                    $teamStatus = 'pending';
                    $pendingRounds[] = $round;
                }
            } else {
                // El equipo no participó / descansó en esta jornada
                $teamStatus = 'rested';
                if ($isTournamentRoundClosed) {
                    $pendingRounds[] = $round;
                }
            }

            $roundsDetail[] = [
                'round'                   => $round,
                'tournament_round_closed' => $isTournamentRoundClosed,
                'team_participated'       => ($matchesCount > 0),
                'team_status'             => $teamStatus, // 'played', 'pending', 'rested'
                'matches_count'           => $matchesCount,
                'finished_matches_count'  => $finishedCount,
                'pending_matches_count'   => ($matchesCount - $finishedCount),
            ];
        }

        // Cargar los partidos del equipo con relaciones
        $detailedMatches = TournamentMatch::with(['localTeam', 'visitorTeam', 'venue'])
            ->where('tournament_id', $tournamentId)
            ->where(function ($q) use ($teamId) {
                $q->where('team_local_id', $teamId)
                  ->orWhere('team_visitor_id', $teamId);
            })
            ->orderBy('round')
            ->orderBy('id')
            ->get();

        return [
            'tournament_id'                  => $tournament->id,
            'team'                           => [
                'id'             => $team->id,
                'name'           => $team->name,
                'logo_url'       => $team->logo_url,
                'logo_variants'  => $team->logo_variants,
                'dominant_color' => $team->dominant_color,
            ],
            'tournament_closed_rounds_count' => count($tournamentClosedRounds),
            'tournament_closed_rounds'       => $tournamentClosedRounds,
            'played_rounds_count'            => count(array_unique($playedRounds)),
            'played_rounds'                  => array_values(array_unique($playedRounds)),
            'pending_rounds_count'           => count(array_unique($pendingRounds)),
            'pending_rounds'                 => array_values(array_unique($pendingRounds)),
            'rounds_detail'                  => $roundsDetail,
            'matches'                        => $detailedMatches,
        ];
    }

    /**
     * Recalcula las jornadas futuras de un torneo en progreso tras agregar nuevos equipos.
     *
     * @param  Tournament $tournament
     * @param  array<int> $newTeamIds
     * @param  string $strategy ('pending_matches' | 'loss_points')
     * @return void
     */
    public function recalculateFutureRounds(Tournament $tournament, array $newTeamIds, string $strategy): void
    {
        $lastFinishedRound = (int) ($tournament->matches()->where('status', 'finished')->max('round') ?? 0);
        $allTeamIds = $tournament->teams()->pluck('teams.id')->values()->all();
        $hasReturnLeg = (bool) $tournament->has_return_leg;

        $regularStageId = Stage::where('tournament_type_id', $tournament->tournament_type_id)
            ->where('name', 'like', '%Fase Regular%')
            ->value('id');

        // Caso 1: El torneo está in_progress pero aún no se ha jugado ningún partido (0 finalizados)
        if ($lastFinishedRound === 0) {
            $tournament->matches()->delete();
            $roundsData = $this->buildRoundRobinRounds($allTeamIds, (bool) $tournament->has_return_leg);

            $matchesToInsert = [];
            foreach ($roundsData as $roundNumber => $pairings) {
                foreach ($pairings as $pair) {
                    $matchesToInsert[] = [
                        'league_id'       => $tournament->league_id,
                        'tournament_id'   => $tournament->id,
                        'stage_id'        => $regularStageId,
                        'round'           => $roundNumber,
                        'team_local_id'   => $pair['local'],
                        'team_visitor_id' => $pair['visitor'],
                        'local_score'     => null,
                        'visitor_score'   => null,
                        'winner_team_id'  => null,
                        'is_draw'         => false,
                        'venue_id'        => null,
                        'match_date'      => null,
                        'status'          => 'pending',
                        'created_at'      => now(),
                        'updated_at'      => now(),
                    ];
                }
            }

            if (! empty($matchesToInsert)) {
                TournamentMatch::insert($matchesToInsert);
            }

            return;
        }

        // Caso 2: Ya se han jugado jornadas (lastFinishedRound > 0)
        // IMPORTANTE: NO eliminamos ni modificamos los partidos ya registrados (tanto finalizados como pendientes).

        // 1. Obtener todos los partidos existentes y mapear los enfrentamientos ya programados
        $existingMatches = $tournament->matches()->get();
        $scheduledPairs = [];
        $teamMatchCountPerRound = [];

        foreach ($existingMatches as $m) {
            $key = $hasReturnLeg
                ? "{$m->team_local_id}-{$m->team_visitor_id}"
                : (min($m->team_local_id, $m->team_visitor_id) . '-' . max($m->team_local_id, $m->team_visitor_id));
            $scheduledPairs[$key] = true;

            $r = (int) $m->round;
            $teamMatchCountPerRound[$r][$m->team_local_id] = ($teamMatchCountPerRound[$r][$m->team_local_id] ?? 0) + 1;
            $teamMatchCountPerRound[$r][$m->team_visitor_id] = ($teamMatchCountPerRound[$r][$m->team_visitor_id] ?? 0) + 1;
        }

        // 2. Identificar los enfrentamientos que faltan por programar para los nuevos equipos
        $missingPairs = [];
        $allCount = count($allTeamIds);

        if ($hasReturnLeg) {
            foreach ($allTeamIds as $t1) {
                foreach ($allTeamIds as $t2) {
                    if ($t1 === $t2) continue;
                    $key = "{$t1}-{$t2}";
                    if (! isset($scheduledPairs[$key])) {
                        $missingPairs[] = ['local' => $t1, 'visitor' => $t2];
                        $scheduledPairs[$key] = true;
                    }
                }
            }
        } else {
            for ($i = 0; $i < $allCount; $i++) {
                for ($j = $i + 1; $j < $allCount; $j++) {
                    $t1 = $allTeamIds[$i];
                    $t2 = $allTeamIds[$j];
                    $key = min($t1, $t2) . '-' . max($t1, $t2);
                    if (! isset($scheduledPairs[$key])) {
                        $missingPairs[] = ($i % 2 === 0)
                            ? ['local' => $t1, 'visitor' => $t2]
                            : ['local' => $t2, 'visitor' => $t1];
                        $scheduledPairs[$key] = true;
                    }
                }
            }
        }

        $matchesToInsert = [];

        // 3. Si la estrategia es 'loss_points', los primeros $lastFinishedRound partidos del nuevo equipo
        // se registran como derrotas por default en las jornadas pasadas (1..$lastFinishedRound)
        if ($strategy === 'loss_points' && $lastFinishedRound > 0) {
            $pendingForFuture = [];
            $missedPerNewTeam = [];
            foreach ($newTeamIds as $nid) {
                $missedPerNewTeam[$nid] = 0;
            }

            foreach ($missingPairs as $pair) {
                $loc = $pair['local'];
                $vis = $pair['visitor'];
                $isNewLocal = in_array($loc, $newTeamIds, true);
                $isNewVisitor = in_array($vis, $newTeamIds, true);

                $newTeamId = $isNewLocal ? $loc : ($isNewVisitor ? $vis : null);
                $rivalId = $isNewLocal ? $vis : $loc;

                if ($newTeamId && $missedPerNewTeam[$newTeamId] < $lastFinishedRound) {
                    $missedPerNewTeam[$newTeamId]++;
                    $roundNum = $missedPerNewTeam[$newTeamId];

                    $matchesToInsert[] = [
                        'league_id'        => $tournament->league_id,
                        'tournament_id'    => $tournament->id,
                        'stage_id'         => $regularStageId,
                        'round'            => $roundNum,
                        'team_local_id'    => $loc,
                        'team_visitor_id'  => $vis,
                        'local_score'      => $isNewLocal ? 0 : 2,
                        'visitor_score'    => $isNewVisitor ? 0 : 2,
                        'winner_team_id'   => $rivalId,
                        'is_draw'          => false,
                        'venue_id'         => null,
                        'match_date'       => null,
                        'status'           => 'finished',
                        'created_at'       => now(),
                        'updated_at'       => now(),
                    ];
                } else {
                    $pendingForFuture[] = $pair;
                }
            }
            $missingPairs = $pendingForFuture;
        }

        // 4. Distribuir los partidos faltantes en jornadas dobles respetando el rol futuro existente
        $startRound = max($lastFinishedRound + 1, 1);
        $currentRound = $startRound;
        $maxMatchesPerRoundForTeam = MatchService::MAX_MATCHES_PER_ROUND_PER_TEAM; // Jornada doble: máximo 2 partidos por equipo en una misma jornada

        while (! empty($missingPairs)) {
            $scheduledInThisRound = false;

            foreach ($missingPairs as $index => $pair) {
                $loc = $pair['local'];
                $vis = $pair['visitor'];

                $locCount = $teamMatchCountPerRound[$currentRound][$loc] ?? 0;
                $visCount = $teamMatchCountPerRound[$currentRound][$vis] ?? 0;

                if ($locCount < $maxMatchesPerRoundForTeam && $visCount < $maxMatchesPerRoundForTeam) {
                    $matchesToInsert[] = [
                        'league_id'        => $tournament->league_id,
                        'tournament_id'    => $tournament->id,
                        'stage_id'         => $regularStageId,
                        'round'            => $currentRound,
                        'team_local_id'    => $loc,
                        'team_visitor_id'  => $vis,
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

                    $teamMatchCountPerRound[$currentRound][$loc] = $locCount + 1;
                    $teamMatchCountPerRound[$currentRound][$vis] = $visCount + 1;
                    $scheduledInThisRound = true;

                    unset($missingPairs[$index]);
                }
            }

            $currentRound++;
        }

        if (! empty($matchesToInsert)) {
            TournamentMatch::insert($matchesToInsert);
        }
    }

    /**
     * Sortea y genera los partidos de la siguiente jornada de un torneo de forma dinámica (On-Demand).
     *
     * @param  int        $tournamentId
     * @param  array<int> $teamIds
     * @param  int|null   $oddTeamId
     * @param  User       $user
     * @return array
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function drawRound(int $tournamentId, array $teamIds, ?int $oddTeamId, User $user): array
    {
        $tournament = Tournament::with(['league', 'currentStage', 'teams'])->findOrFail($tournamentId);

        // Validación de permisos
        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para realizar el sorteo de jornadas en este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        // Validación de estado del torneo
        if (in_array($tournament->status, ['finished', 'cancelled'], true)) {
            throw new InvalidArgumentException('No se pueden generar jornadas para un torneo que ya ha finalizado o está cancelado.');
        }

        $stageName = $tournament->currentStage?->name ?? '';
        if (preg_match('/(liguilla|cuartos|semifinal|final|eliminatoria)/i', $stageName)) {
            throw new InvalidArgumentException('No se pueden sortear jornadas de fase regular cuando el torneo ya se encuentra en liguilla o fase final.');
        }

        $cleanTeamIds = array_values(array_unique(array_map('intval', $teamIds)));
        $teamCount = count($cleanTeamIds);

        if ($teamCount < 2) {
            throw new InvalidArgumentException('Debes proporcionar al menos 2 equipos para realizar el sorteo.');
        }

        // Validación de paridad
        $isOdd = ($teamCount % 2 !== 0);
        if ($isOdd) {
            if (empty($oddTeamId) || ! in_array((int) $oddTeamId, $cleanTeamIds, true)) {
                throw new InvalidArgumentException('La cantidad de equipos es impar (' . $teamCount . '). Debes indicar un odd_team_id válido perteneciente a los equipos seleccionados para jugar doble jornada.');
            }
        }

        // Validación de pertenencia de equipos a la liga
        $invalidTeamsCount = Team::whereIn('id', $cleanTeamIds)
            ->where('league_id', '!=', $tournament->league_id)
            ->count();

        if ($invalidTeamsCount > 0) {
            throw new InvalidArgumentException('Uno o más equipos seleccionados no pertenecen a la liga correspondiente al torneo.');
        }

        // Validación estricta: todos los equipos deben estar previamente inscritos en este torneo
        $enrolledTeamIds = $tournament->teams()
            ->wherePivot('is_active', true)
            ->pluck('teams.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $notEnrolled = array_diff($cleanTeamIds, $enrolledTeamIds);
        if (! empty($notEnrolled)) {
            throw new InvalidArgumentException('Uno o más equipos seleccionados no se encuentran inscritos (o están inactivos) en este torneo.');
        }

        // Determinación de la siguiente jornada (excluye amistosos)
        $lastRound = (int) ($tournament->matches()->where('is_friendly', false)->max('round') ?? 0);
        $nextRound = $lastRound + 1;

        // Validación: la jornada actual (y cualquier jornada previa) debe estar concluida (excluye amistosos)
        if ($lastRound > 0) {
            $unfinishedRound = TournamentMatch::where('tournament_id', $tournament->id)
                ->where('is_friendly', false)
                ->where('status', '!=', 'finished')
                ->min('round');

            if ($unfinishedRound !== null) {
                throw new InvalidArgumentException("No se puede generar una nueva jornada porque la jornada actual (Jornada {$unfinishedRound}) aún no ha concluido. Todos sus partidos deben estar finalizados.");
            }
        }

        // Búsqueda de etapa 'Fase Regular'
        $regularStageId = Stage::where('tournament_type_id', $tournament->tournament_type_id)
            ->where('name', 'like', '%Fase Regular%')
            ->value('id') ?? $tournament->current_stage_id;

        // Historial de enfrentamientos oficiales previos en el torneo (excluye amistosos)
        $existingMatches = TournamentMatch::where('tournament_id', $tournament->id)
            ->where('is_friendly', false)
            ->get();
        $faceoffCount = [];
        $previousMatches = [];
        $localMatchesCount = array_fill_keys($cleanTeamIds, 0);

        foreach ($existingMatches as $m) {
            $t1 = (int) $m->team_local_id;
            $t2 = (int) $m->team_visitor_id;
            $key = min($t1, $t2) . '-' . max($t1, $t2);
            $faceoffCount[$key] = ($faceoffCount[$key] ?? 0) + 1;
            $previousMatches[$key][] = ['local' => $t1, 'visitor' => $t2];
            if (isset($localMatchesCount[$t1])) {
                $localMatchesCount[$t1]++;
            }
        }

        $maxFaceoffs = $tournament->has_return_leg ? 2 : 1;

        // Ejecutar algoritmo de emparejamiento
        if ($isOdd) {
            $pairings = $this->solveOddPairings($cleanTeamIds, (int) $oddTeamId, $faceoffCount, $maxFaceoffs);
        } else {
            $pairings = $this->solveEvenPairings($cleanTeamIds, $faceoffCount, $maxFaceoffs);
        }

        if ($pairings === null) {
            throw new InvalidArgumentException('No es posible generar una jornada sin repetir rivales con los equipos seleccionados. Es posible que hayan agotado sus enfrentamientos disponibles en la fase regular.');
        }

        // Balancear condición de Local vs Visitante
        $preparedMatches = [];
        foreach ($pairings as $pair) {
            $tA = $pair[0];
            $tB = $pair[1];
            $key = min($tA, $tB) . '-' . max($tA, $tB);
            $history = $previousMatches[$key] ?? [];

            if (! empty($history)) {
                // En torneo con vuelta, invertimos la localía del último enfrentamiento
                $lastPrev = end($history);
                if ($lastPrev['local'] === $tA) {
                    $local = $tB;
                    $visitor = $tA;
                } else {
                    $local = $tA;
                    $visitor = $tB;
                }
            } else {
                // Asignar como local al equipo que acumule menos partidos jugados como local
                if (($localMatchesCount[$tA] ?? 0) <= ($localMatchesCount[$tB] ?? 0)) {
                    $local = $tA;
                    $visitor = $tB;
                } else {
                    $local = $tB;
                    $visitor = $tA;
                }
            }

            $localMatchesCount[$local] = ($localMatchesCount[$local] ?? 0) + 1;
            $preparedMatches[] = [
                'local'   => $local,
                'visitor' => $visitor,
            ];
        }

        // Validación estricta: máximo 2 partidos por equipo por jornada (oficiales + amistosos combinados)
        $existingRoundMatches = TournamentMatch::where('tournament_id', $tournament->id)
            ->where('round', $nextRound)
            ->get(['team_local_id', 'team_visitor_id']);

        $roundMatchCounts = [];
        foreach ($existingRoundMatches as $m) {
            $roundMatchCounts[(int) $m->team_local_id] = ($roundMatchCounts[(int) $m->team_local_id] ?? 0) + 1;
            $roundMatchCounts[(int) $m->team_visitor_id] = ($roundMatchCounts[(int) $m->team_visitor_id] ?? 0) + 1;
        }

        foreach ($preparedMatches as $pm) {
            $roundMatchCounts[$pm['local']] = ($roundMatchCounts[$pm['local']] ?? 0) + 1;
            $roundMatchCounts[$pm['visitor']] = ($roundMatchCounts[$pm['visitor']] ?? 0) + 1;
        }

        foreach ($roundMatchCounts as $tid => $count) {
            if ($count > MatchService::MAX_MATCHES_PER_ROUND_PER_TEAM) {
                $teamName = $tournament->teams->firstWhere('id', $tid)?->name ?? "Equipo #{$tid}";
                throw new InvalidArgumentException(
                    "El equipo {$teamName} excedería el límite máximo de " . MatchService::MAX_MATCHES_PER_ROUND_PER_TEAM . " partidos en la Jornada {$nextRound} (contando partidos oficiales y amistosos)."
                );
            }
        }

        return DB::transaction(function () use ($tournament, $cleanTeamIds, $nextRound, $regularStageId, $preparedMatches, $oddTeamId, $isOdd): array {
            // 1. Registrar participantes de la jornada en tournament_round_draws
            $drawsToInsert = [];
            foreach ($cleanTeamIds as $tid) {
                $drawsToInsert[] = [
                    'tournament_id' => $tournament->id,
                    'team_id'       => $tid,
                    'round'         => $nextRound,
                    'created_at'    => now(),
                    'updated_at'    => now(),
                ];
            }
            TournamentRoundDraw::insert($drawsToInsert);

            // 2. Insertar partidos directamente en tournament_matches
            $matchesToInsert = [];
            foreach ($preparedMatches as $pm) {
                $matchesToInsert[] = [
                    'league_id'        => $tournament->league_id,
                    'tournament_id'    => $tournament->id,
                    'stage_id'         => $regularStageId,
                    'round'            => $nextRound,
                    'team_local_id'    => $pm['local'],
                    'team_visitor_id'  => $pm['visitor'],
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
            TournamentMatch::insert($matchesToInsert);

            // 3. Actualizar estado y etapa del torneo si estaba en draft
            $tournament->update([
                'status'           => 'in_progress',
                'current_stage_id' => $regularStageId ?? $tournament->current_stage_id,
            ]);

            $createdMatches = TournamentMatch::with(['localTeam', 'visitorTeam', 'stage'])
                ->where('tournament_id', $tournament->id)
                ->where('round', $nextRound)
                ->orderBy('id')
                ->get();

            $doubleTeam = $isOdd ? Team::find($oddTeamId) : null;

            return [
                'tournament'               => $tournament->fresh(['league', 'category', 'tournamentType', 'currentStage']),
                'round'                    => $nextRound,
                'total_matches'            => count($matchesToInsert),
                'participating_teams_count'=> count($cleanTeamIds),
                'has_double_match'         => $isOdd,
                'double_match_team'        => $doubleTeam ? [
                    'id'   => $doubleTeam->id,
                    'name' => $doubleTeam->name,
                ] : null,
                'matches'                  => $createdMatches,
            ];
        });
    }

    /**
     * Resuelve emparejamientos para un conjunto par de equipos usando backtracking
     * con heurística de menor número de candidatos restantes (MRV).
     *
     * @param  array<int> $remainingTeams
     * @param  array<string, int> $faceoffCount
     * @param  int $maxFaceoffs
     * @return array<int, array{0: int, 1: int}>|null
     */
    private function solveEvenPairings(array $remainingTeams, array $faceoffCount, int $maxFaceoffs): ?array
    {
        if (empty($remainingTeams)) {
            return [];
        }

        // Construir lista de candidatos válidos para cada equipo
        $candidates = [];
        foreach ($remainingTeams as $t1) {
            $candidates[$t1] = [];
            foreach ($remainingTeams as $t2) {
                if ($t1 === $t2) {
                    continue;
                }
                $key = min($t1, $t2) . '-' . max($t1, $t2);
                if (($faceoffCount[$key] ?? 0) < $maxFaceoffs) {
                    $candidates[$t1][] = $t2;
                }
            }
        }

        // Si algún equipo no tiene ningún rival disponible, esta rama no tiene solución
        foreach ($candidates as $t => $cList) {
            if (empty($cList)) {
                return null;
            }
        }

        // Ordenar equipos por cantidad de candidatos (MRV - más restringido primero)
        uasort($candidates, fn ($a, $b) => count($a) <=> count($b));
        $firstTeam = array_key_first($candidates);
        $opponentOptions = $candidates[$firstTeam];

        foreach ($opponentOptions as $opponent) {
            $rest = array_values(array_diff($remainingTeams, [$firstTeam, $opponent]));
            $subSolution = $this->solveEvenPairings($rest, $faceoffCount, $maxFaceoffs);
            if ($subSolution !== null) {
                return array_merge([[$firstTeam, $opponent]], $subSolution);
            }
        }

        return null;
    }

    /**
     * Resuelve emparejamientos para un conjunto impar de equipos donde oddTeamId juega doble.
     *
     * @param  array<int> $allTeams
     * @param  int $oddTeamId
     * @param  array<string, int> $faceoffCount
     * @param  int $maxFaceoffs
     * @return array<int, array{0: int, 1: int}>|null
     */
    private function solveOddPairings(array $allTeams, int $oddTeamId, array $faceoffCount, int $maxFaceoffs): ?array
    {
        $otherTeams = array_values(array_diff($allTeams, [$oddTeamId]));

        // Buscar todos los rivales disponibles para oddTeamId
        $validOpponentsForOdd = [];
        foreach ($otherTeams as $ot) {
            $key = min($oddTeamId, $ot) . '-' . max($oddTeamId, $ot);
            if (($faceoffCount[$key] ?? 0) < $maxFaceoffs) {
                $validOpponentsForOdd[] = $ot;
            }
        }

        if (count($validOpponentsForOdd) < 2) {
            return null;
        }

        // Probar pares de rivales (R1, R2) para oddTeamId
        $totalOpponents = count($validOpponentsForOdd);
        for ($i = 0; $i < $totalOpponents; $i++) {
            for ($j = $i + 1; $j < $totalOpponents; $j++) {
                $r1 = $validOpponentsForOdd[$i];
                $r2 = $validOpponentsForOdd[$j];

                $remainingForEven = array_values(array_diff($otherTeams, [$r1, $r2]));
                $evenSolution = $this->solveEvenPairings($remainingForEven, $faceoffCount, $maxFaceoffs);

                if ($evenSolution !== null) {
                    return array_merge(
                        [[$oddTeamId, $r1], [$oddTeamId, $r2]],
                        $evenSolution
                    );
                }
            }
        }

        return null;
    }
}
