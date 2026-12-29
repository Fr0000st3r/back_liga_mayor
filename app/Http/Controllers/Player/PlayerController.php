<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Http\Requests\Player\StorePlayerRequest;
use App\Http\Requests\Player\UpdatePlayerRequest;
use App\Services\Activity\ActivityTracker;
use App\Services\Player\PlayerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlayerController extends Controller
{
    public function __construct(
        private readonly PlayerService $playerService,
        private readonly ActivityTracker $activityTracker,
    ) {}

    /**
     * Obtiene el listado de jugadores de un equipo específico.
     */
    public function getByTeam(int $teamId, Request $request): JsonResponse
    {
        try {
            $players = $this->playerService->getPlayersByTeam(
                $teamId,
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
            'message' => 'Jugadores obtenidos exitosamente.',
            'data'    => $players,
        ], 200);
    }

    /**
     * Almacena un nuevo jugador en un equipo.
     */
    public function store(StorePlayerRequest $request): JsonResponse
    {
        try {
            $player = $this->playerService->createPlayer(
                $request->validated(),
                $request->user(),
                $request->file('photo'),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        $this->activityTracker->track(
            eventName: 'player_created',
            user: $request->user(),
            section: 'equipos',
            metadata: ['player_id' => $player->id, 'team_id' => $player->team_id],
            request: $request,
        );

        return response()->json([
            'status'  => true,
            'message' => 'Jugador registrado exitosamente.',
            'data'    => $this->formatPlayer($player),
        ], 201);
    }

    /**
     * Actualiza los datos de un jugador existente.
     */
    public function update(int $id, UpdatePlayerRequest $request): JsonResponse
    {
        try {
            $player = $this->playerService->updatePlayer(
                $id,
                $request->validated(),
                $request->user(),
                $request->file('photo'),
            );
        } catch (AuthorizationException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 403);
        }

        $this->activityTracker->track(
            eventName: 'player_edited',
            user: $request->user(),
            section: 'equipos',
            metadata: ['player_id' => $player->id, 'team_id' => $player->team_id],
            request: $request,
        );

        return response()->json([
            'status'  => true,
            'message' => 'Jugador actualizado exitosamente.',
            'data'    => $this->formatPlayer($player),
        ], 200);
    }

    private function formatPlayer(\App\Models\Player $player): array
    {
        return [
            'id'         => $player->id,
            'team_id'    => $player->team_id,
            'person_id'  => $player->person_id,
            'number'     => $player->number,
            'photo'      => $player->photo,
            'is_active'  => $player->is_active,
            'person'     => [
                'id'         => $player->person->id,
                'name'       => $player->person->name,
                'last_name'  => $player->person->last_name,
                'birth_date' => $player->person->birth_date?->format('Y-m-d'),
            ],
            'team'       => [
                'id'   => $player->team->id,
                'name' => $player->team->name,
            ],
            'created_at' => $player->created_at,
        ];
    }
}
