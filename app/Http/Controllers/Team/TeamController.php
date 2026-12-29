<?php

namespace App\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\StoreTeamRequest;
use App\Services\Activity\ActivityTracker;
use App\Services\Team\TeamService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

use InvalidArgumentException;

class TeamController extends Controller
{
    public function __construct(
        private readonly TeamService $teamService,
        private readonly ActivityTracker $activityTracker,
    ) {}

    /**
     * Obtiene el listado de equipos de la liga del usuario autenticado.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $teams = $this->teamService->getTeams(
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
            'message' => 'Equipos obtenidos exitosamente.',
            'data'    => $teams,
        ], 200);
    }

    /**
     * Obtiene el listado de equipos de una liga específica (retrocompatibilidad).
     */
    public function getByLeague(int $leagueId, Request $request): JsonResponse
    {
        try {
            $teams = $this->teamService->getTeamsByLeague(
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
            'message' => 'Equipos obtenidos exitosamente.',
            'data'    => $teams,
        ], 200);
    }

    /**
     * Almacena un nuevo equipo en la liga del usuario.
     */
    public function store(StoreTeamRequest $request): JsonResponse
    {
        try {
            $team = $this->teamService->createTeam(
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
            eventName: 'team_created',
            user: $request->user(),
            leagueId: $team->league_id,
            section: 'equipos',
            metadata: ['team_id' => $team->id, 'team_name' => $team->name],
            request: $request,
        );

        return response()->json([
            'status'  => true,
            'message' => 'Equipo creado exitosamente.',
            'data'    => [
                'id'             => $team->id,
                'league_id'      => $team->league_id,
                'name'           => $team->name,
                'logo_url'       => $team->logo_url,
                'logo_variants'  => $team->logo_variants,
                'dominant_color' => $team->dominant_color,
                'is_active'      => $team->is_active,
                'created_at'     => $team->created_at,
            ],
        ], 201);
    }

    /**
     * Regenera el escudo con IA de un equipo.
     */
    public function regenerateLogo(int $teamId, Request $request, \App\Services\AI\TeamLogoGeneratorService $logoService): JsonResponse
    {
        try {
            $team = $this->teamService->regenerateTeamLogo(
                $teamId,
                $request->user(),
                $logoService,
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Escudo del equipo generado exitosamente con IA.',
            'data'    => [
                'id'             => $team->id,
                'league_id'      => $team->league_id,
                'name'           => $team->name,
                'logo_url'       => $team->logo_url,
                'logo_variants'  => $team->logo_variants,
                'dominant_color' => $team->dominant_color,
                'is_active'      => $team->is_active,
                'updated_at'     => $team->updated_at,
            ],
        ], 200);
    }

    /**
     * Sirve el archivo de logo del equipo a través de la API (redirecciona si vive en R2/CDN),
     * validando que el equipo pertenezca a la liga del usuario autenticado.
     */
    public function logoImage(int $teamId, Request $request)
    {
        $user = $request->user();
        $team = \App\Models\Team::with('league')->findOrFail($teamId);

        if (! $user || ! in_array($user->user_type_id, [1, 2, 3], true)) {
            return response()->json([
                'status'  => false,
                'message' => 'No tienes permisos para realizar esta acción.',
            ], 403);
        }

        if ($user->user_type_id === 3 && $team->league?->owner_id !== $user->id) {
            return response()->json([
                'status'  => false,
                'message' => 'No tienes permisos para acceder al logo de este equipo.',
            ], 403);
        }

        if (! $team->logo_url) {
            abort(404);
        }

        if (str_starts_with($team->logo_url, 'http://') || str_starts_with($team->logo_url, 'https://')) {
            return redirect()->away($team->logo_url);
        }

        $relativePath = ltrim(str_replace('/storage/', '', parse_url($team->logo_url, PHP_URL_PATH) ?? ''), '/');
        $publicRoot = realpath(storage_path('app/public'));
        $fullPath = realpath(storage_path('app/public/' . $relativePath));

        if (! $publicRoot || ! $fullPath || ! str_starts_with($fullPath, $publicRoot . DIRECTORY_SEPARATOR) || ! is_file($fullPath)) {
            abort(404);
        }

        return response()->file($fullPath);
    }
}
