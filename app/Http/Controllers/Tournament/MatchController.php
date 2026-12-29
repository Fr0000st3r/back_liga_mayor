<?php

namespace App\Http\Controllers\Tournament;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tournament\RecordMatchScoreRequest;
use App\Models\TournamentMatch;
use App\Services\Activity\ActivityTracker;
use App\Services\Tournament\MatchService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class MatchController extends Controller
{
    public function __construct(
        private readonly MatchService $matchService,
        private readonly ActivityTracker $activityTracker,
    ) {}

    /**
     * Crea un partido amistoso en un torneo (sin puntaje ni métricas).
     */
    public function storeFriendly(int $tournamentId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'team_local_id'   => ['required', 'integer', 'exists:teams,id'],
            'team_visitor_id' => ['required', 'integer', 'exists:teams,id', 'different:team_local_id'],
            'round'           => ['required', 'integer', 'min:1'],
        ]);

        try {
            $match = $this->matchService->createFriendlyMatch(
                $tournamentId,
                $validated,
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
            'message' => 'Partido amistoso creado exitosamente.',
            'data'    => $match,
        ], 201);
    }

    /**
     * Registra el marcador final de un partido.
     */
    public function recordScore(int $matchId, RecordMatchScoreRequest $request): JsonResponse
    {
        $existing = TournamentMatch::find($matchId);
        $wasFinished = $existing?->status === 'finished';

        try {
            $match = $this->matchService->recordScore(
                $matchId,
                $request->validated(),
                $request->user(),
            );
        } catch (AuthorizationException $e) {
            $this->activityTracker->track(
                eventName: 'api_error',
                user: $request->user(),
                leagueId: $existing?->league_id,
                section: 'fixture',
                metadata: ['action' => 'record_score', 'match_id' => $matchId, 'code' => 403],
                request: $request,
            );

            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        } catch (InvalidArgumentException $e) {
            $this->activityTracker->track(
                eventName: 'api_error',
                user: $request->user(),
                leagueId: $existing?->league_id,
                section: 'fixture',
                metadata: ['action' => 'record_score', 'match_id' => $matchId, 'code' => 422],
                request: $request,
            );

            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $this->activityTracker->track(
            eventName: $wasFinished ? 'score_edited' : 'score_saved',
            user: $request->user(),
            leagueId: $match->league_id,
            section: 'fixture',
            metadata: [
                'tournament_id' => $match->tournament_id,
                'match_id'      => $match->id,
                'round'         => $match->round,
                'local_score'   => $match->local_score,
                'visitor_score' => $match->visitor_score,
            ],
            request: $request,
        );

        return response()->json([
            'status'  => true,
            'message' => 'Marcador final registrado exitosamente.',
            'data'    => $match,
        ], 200);
    }
}
