<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Http\Requests\League\StoreLeagueRequest;
use App\Http\Requests\League\UpdateLeagueRequest;
use App\Services\Activity\ActivityTracker;
use App\Services\League\LeagueService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class LeagueController extends Controller
{
    public function __construct(
        private readonly LeagueService $leagueService,
        private readonly ActivityTracker $activityTracker,
    ) {}

    /**
     * Obtiene la liga del usuario autenticado (1 Cuenta = 1 Liga).
     */
    public function showMyLeague(Request $request): JsonResponse
    {
        $league = $this->leagueService->getMyLeague($request->user());

        if (! $league) {
            return response()->json([
                'status'  => false,
                'message' => 'No tienes una liga asociada a tu cuenta.',
            ], 404);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Liga obtenida exitosamente.',
            'data'    => $league,
        ], 200);
    }

    /**
     * Actualiza el perfil de la liga del usuario autenticado.
     */
    public function updateMyLeague(UpdateLeagueRequest $request): JsonResponse
    {
        try {
            $league = $this->leagueService->updateMyLeague(
                $request->validated(),
                $request->user(),
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $this->activityTracker->track(
            eventName: 'league_settings_changed',
            user: $request->user(),
            leagueId: $league->id,
            section: 'configuracion',
            metadata: ['league_id' => $league->id],
            request: $request,
        );

        return response()->json([
            'status'  => true,
            'message' => 'Liga actualizada exitosamente.',
            'data'    => $league,
        ], 200);
    }

    /**
     * Obtiene el listado de ligas según los permisos del usuario autenticado (Superadmin/Admin).
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $leagues = $this->leagueService->getLeaguesForUser($request->user());
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Ligas obtenidas exitosamente.',
            'data'    => $leagues,
        ], 200);
    }

    /**
     * Almacena una nueva liga creada por el usuario autenticado (rechaza si ya tiene una).
     */
    public function store(StoreLeagueRequest $request): JsonResponse
    {
        try {
            $league = $this->leagueService->createLeague(
                $request->validated(),
                $request->user()->id,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Liga creada exitosamente.',
            'data'    => [
                'id'          => $league->id,
                'name'        => $league->name,
                'slug'        => $league->slug,
                'description' => $league->description,
                'logo'        => $league->logo,
                'owner_id'    => $league->owner_id,
                'is_active'   => $league->is_active,
                'created_at'  => $league->created_at,
            ],
        ], 201);
    }
}
