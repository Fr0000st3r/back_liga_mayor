<?php

namespace App\Http\Controllers\Tournament;

use App\Http\Controllers\Controller;
use App\Services\Tournament\StandingsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StandingsController extends Controller
{
    public function __construct(
        private readonly StandingsService $standingsService,
    ) {}

    /**
     * Obtiene la tabla general de posiciones de un torneo.
     */
    public function index(int $tournamentId, Request $request): JsonResponse
    {
        try {
            $data = $this->standingsService->getStandings(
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
            'message' => 'Tabla de posiciones obtenida exitosamente.',
            'data'    => $data,
        ], 200);
    }
}
