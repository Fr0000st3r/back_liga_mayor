<?php

namespace App\Http\Controllers\Tournament;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tournament\AddTeamsToTournamentRequest;
use App\Http\Requests\Tournament\DrawRoundRequest;
use App\Http\Requests\Tournament\GenerateFixtureRequest;
use App\Http\Requests\Tournament\StoreTournamentRequest;
use App\Http\Requests\Tournament\UpdateTournamentRequest;
use App\Services\Activity\ActivityTracker;
use App\Services\Tournament\FixtureService;
use App\Services\Tournament\TournamentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class TournamentController extends Controller
{
    public function __construct(
        private readonly TournamentService $tournamentService,
        private readonly FixtureService $fixtureService,
        private readonly ActivityTracker $activityTracker,
    ) {}

    /**
     * Genera el rol de juegos (fixture) de Todos contra Todos (Round Robin) para el torneo.
     */
    public function generateFixture(int $tournamentId, GenerateFixtureRequest $request): JsonResponse
    {
        $allowDoubleMatch = (bool) $request->input('allow_double_match', false);

        try {
            $result = $this->fixtureService->generateRoundRobinFixture(
                $tournamentId,
                $request->user(),
                $allowDoubleMatch,
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Rol de juegos generado exitosamente.',
            'data'    => $result,
        ], 200);
    }

    /**
     * Sortea y genera los partidos de la siguiente jornada de un torneo de forma dinámica (On-Demand).
     */
    public function drawRound(int $tournamentId, DrawRoundRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $teamIds = $validated['team_ids'];
        $oddTeamId = $validated['odd_team_id'] ?? null;

        try {
            $result = $this->fixtureService->drawRound(
                $tournamentId,
                $teamIds,
                $oddTeamId,
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status'  => true,
            'message' => "Jornada {$result['round']} sorteada y generada exitosamente.",
            'data'    => $result,
        ], 200);
    }

    /**
     * Obtiene los partidos generados de un torneo organizados por jornada.
     */
    public function getMatches(int $tournamentId, Request $request): JsonResponse
    {
        $rawTeamId = $request->query('team_id');
        $teamId = null;

        if ($rawTeamId !== null && $rawTeamId !== '') {
            if (filter_var($rawTeamId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                return response()->json([
                    'status'  => false,
                    'message' => 'El parámetro team_id debe ser un entero positivo.',
                ], 422);
            }

            $teamId = (int) $rawTeamId;
        }

        try {
            $matches = $this->fixtureService->getTournamentMatches(
                $tournamentId,
                $request->user(),
                $teamId,
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Partidos del torneo obtenidos exitosamente.',
            'data'    => $matches,
        ], 200);
    }

    /**
     * Obtiene el resumen del estado de las jornadas de un torneo (cerradas, pendientes y activa).
     */
    public function getRoundsSummary(int $tournamentId, Request $request): JsonResponse
    {
        try {
            $summary = $this->fixtureService->getRoundsSummary(
                $tournamentId,
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Resumen de jornadas obtenido exitosamente.',
            'data'    => $summary,
        ], 200);
    }

    /**
     * Obtiene el estado de jornadas y partidos de un equipo específico en el torneo.
     */
    public function getTeamRoundsStatus(int $tournamentId, int $teamId, Request $request): JsonResponse
    {
        try {
            $data = $this->fixtureService->getTeamRoundsStatus(
                $tournamentId,
                $teamId,
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Estado de jornadas del equipo obtenido exitosamente.',
            'data'    => $data,
        ], 200);
    }

    /**
     * Obtiene el listado de torneos de la liga del usuario autenticado.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $tournaments = $this->tournamentService->getTournaments(
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Torneos obtenidos exitosamente.',
            'data'    => $tournaments,
        ], 200);
    }

    /**
     * Obtiene el listado de torneos de una liga (retrocompatibilidad).
     */
    public function getByLeague(int $leagueId, Request $request): JsonResponse
    {
        try {
            $tournaments = $this->tournamentService->getTournamentsByLeague(
                $leagueId,
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Torneos obtenidos exitosamente.',
            'data'    => $tournaments,
        ], 200);
    }

    /**
     * Obtiene la información detallada de un torneo.
     */
    public function show(int $tournamentId, Request $request): JsonResponse
    {
        try {
            $tournament = $this->tournamentService->getTournamentById(
                $tournamentId,
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Torneo obtenido exitosamente.',
            'data'    => $tournament,
        ], 200);
    }

    /**
     * Almacena un nuevo torneo.
     */
    public function store(StoreTournamentRequest $request): JsonResponse
    {
        try {
            $tournament = $this->tournamentService->createTournament(
                $request->validated(),
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Torneo creado exitosamente.',
            'data'    => [
                'id'                     => $tournament->id,
                'league_id'              => $tournament->league_id,
                'category_id'            => $tournament->category_id,
                'name'                   => $tournament->name,
                'tournament_type_id'     => $tournament->tournament_type_id,
                'tournament_type'        => [
                    'id'   => $tournament->tournamentType?->id,
                    'name' => $tournament->tournamentType?->name,
                ],
                'current_stage_id'       => $tournament->current_stage_id,
                'current_stage'          => [
                    'id'   => $tournament->currentStage?->id,
                    'name' => $tournament->currentStage?->name,
                ],
                'has_return_leg'         => $tournament->has_return_leg,
                'has_playoffs'           => $tournament->has_playoffs,
                'playoff_teams_count'    => $tournament->playoff_teams_count,
                'playoff_has_return_leg' => $tournament->playoff_has_return_leg,
                'points_per_win'         => $tournament->points_per_win,
                'points_per_draw'        => $tournament->points_per_draw,
                'points_per_loss'        => $tournament->points_per_loss,
                'points_per_penalty_win' => $tournament->points_per_penalty_win,
                'status'                 => $tournament->status,
                'is_active'              => $tournament->is_active,
                'category'               => [
                    'id'   => $tournament->category?->id,
                    'name' => $tournament->category?->name,
                ],
                'created_at'             => $tournament->created_at,
            ],
        ], 201);
    }

    /**
     * Actualiza las reglas permitidas de un torneo.
     */
    public function update(int $tournamentId, UpdateTournamentRequest $request): JsonResponse
    {
        try {
            $tournament = $this->tournamentService->updateTournament(
                $tournamentId,
                $request->validated(),
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $this->activityTracker->track(
            eventName: 'rules_changed',
            user: $request->user(),
            leagueId: $tournament->league_id,
            section: 'configuracion',
            metadata: ['tournament_id' => $tournament->id],
            request: $request,
        );

        return response()->json([
            'status'  => true,
            'message' => 'Reglas del torneo actualizadas exitosamente.',
            'data'    => $tournament,
        ], 200);
    }

    /**
     * Agrega uno o varios equipos al torneo.
     */
    public function addTeams(int $tournamentId, AddTeamsToTournamentRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $teamIds = isset($validated['team_ids']) 
            ? (array) $validated['team_ids'] 
            : [(int) $validated['team_id']];
        $pastRoundsStrategy = $validated['past_rounds_strategy'] ?? null;

        try {
            $tournament = $this->tournamentService->addTeamsToTournament(
                $tournamentId,
                $teamIds,
                $request->user(),
                $pastRoundsStrategy,
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Equipos agregados al torneo exitosamente.',
            'data'    => $tournament,
        ], 200);
    }

    /**
     * Obtiene los equipos inscritos en un torneo.
     */
    public function getTeams(int $tournamentId, Request $request): JsonResponse
    {
        try {
            $teams = $this->tournamentService->getTournamentTeams(
                $tournamentId,
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Equipos del torneo obtenidos exitosamente.',
            'data'    => $teams,
        ], 200);
    }

    /**
     * Obtiene el catálogo de tipos de torneos y sus etapas.
     */
    public function getTypes(): JsonResponse
    {
        $types = $this->tournamentService->getTournamentTypes();

        return response()->json([
            'status'  => true,
            'message' => 'Tipos de torneo y etapas obtenidos exitosamente.',
            'data'    => $types,
        ], 200);
    }
}
