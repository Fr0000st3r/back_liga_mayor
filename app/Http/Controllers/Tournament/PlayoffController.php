<?php

namespace App\Http\Controllers\Tournament;

use App\Http\Controllers\Controller;
use App\Services\Tournament\PlayoffService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PlayoffController extends Controller
{
    public function __construct(
        private readonly PlayoffService $playoffService,
    ) {}

    /**
     * Avanza dinámicamente la Liguilla a la siguiente ronda o declara al Campeón.
     */
    public function advance(int $tournamentId, Request $request): JsonResponse
    {
        try {
            $data = $this->playoffService->advancePlayoffs(
                $tournamentId,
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

        $message = match ($data['action'] ?? '') {
            'playoffs_started'     => 'Liguilla iniciada exitosamente.',
            'stage_advanced'       => "Liguilla avanzada exitosamente a {$data['next_stage']->name}.",
            'tournament_finished'  => "¡Torneo finalizado! Campeón: {$data['champion']->name}.",
            default                => 'Liguilla procesada exitosamente.',
        };

        return response()->json([
            'status'  => true,
            'message' => $message,
            'data'    => $data,
        ], 200);
    }

    /**
     * Alias retrocompatible para generar/avanzar la Liguilla.
     */
    public function generate(int $tournamentId, Request $request): JsonResponse
    {
        return $this->advance($tournamentId, $request);
    }
}
