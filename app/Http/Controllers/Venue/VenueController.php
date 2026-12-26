<?php

namespace App\Http\Controllers\Venue;

use App\Http\Controllers\Controller;
use App\Http\Requests\Venue\StoreVenueRequest;
use App\Services\Venue\VenueService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class VenueController extends Controller
{
    public function __construct(
        private readonly VenueService $venueService,
    ) {}

    /**
     * Obtiene el listado de sedes de la liga del usuario autenticado.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $venues = $this->venueService->getVenues(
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
            'message' => 'Sedes obtenidas exitosamente.',
            'data'    => $venues,
        ], 200);
    }

    /**
     * Almacena o actualiza la sede (venue) de la liga del usuario autenticado.
     */
    public function store(StoreVenueRequest $request): JsonResponse
    {
        try {
            $venue = $this->venueService->createVenue(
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

        $statusCode = $venue->wasRecentlyCreated ? 201 : 200;
        $message = $venue->wasRecentlyCreated
            ? 'Sede registrada exitosamente.'
            : 'Sede actualizada exitosamente.';

        return response()->json([
            'status'  => true,
            'message' => $message,
            'data'    => [
                'id'           => $venue->id,
                'league_id'    => $venue->league_id,
                'address'      => $venue->address,
                'location_url' => $venue->location_url,
                'is_active'    => $venue->is_active,
                'created_at'   => $venue->created_at,
                'updated_at'   => $venue->updated_at,
            ],
        ], $statusCode);
    }

    /**
     * Almacena o actualiza la sede (venue) de una liga específica (retrocompatibilidad).
     */
    public function storeByLeague(int $leagueId, StoreVenueRequest $request): JsonResponse
    {
        try {
            $venue = $this->venueService->createVenue(
                $request->validated(),
                $request->user(),
                $leagueId,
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

        $statusCode = $venue->wasRecentlyCreated ? 201 : 200;
        $message = $venue->wasRecentlyCreated
            ? 'Sede registrada exitosamente para la liga.'
            : 'Sede actualizada exitosamente para la liga.';

        return response()->json([
            'status'  => true,
            'message' => $message,
            'data'    => [
                'id'           => $venue->id,
                'league_id'    => $venue->league_id,
                'address'      => $venue->address,
                'location_url' => $venue->location_url,
                'is_active'    => $venue->is_active,
                'created_at'   => $venue->created_at,
                'updated_at'   => $venue->updated_at,
            ],
        ], $statusCode);
    }
}
