<?php

namespace App\Services\Player;

use App\Models\Person;
use App\Models\Player;
use App\Models\Team;
use App\Models\User;
use App\Services\Media\MediaStorageService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class PlayerService
{
    public function __construct(
        private readonly MediaStorageService $mediaStorage,
    ) {}
    /**
     * Obtiene el listado de jugadores de un equipo específico según los permisos del usuario.
     *
     * @param  int $teamId
     * @param  User $user
     * @return Collection<int, Player>
     * @throws AuthorizationException
     */
    public function getPlayersByTeam(int $teamId, User $user): Collection
    {
        $team = Team::with('league')->findOrFail($teamId);

        // Usuarios tipo 1 y 2 pueden ver jugadores de cualquier equipo
        // Usuarios tipo 3 solo de equipos en ligas que les pertenecen
        if ($user->user_type_id === 3 && $team->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar los jugadores de este equipo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return Player::with('person')
            ->where('team_id', $teamId)
            ->get();
    }
    /**
     * Crea un registro de Persona y su correspondiente Jugador asociado a un equipo.
     * Se ejecuta dentro de una transacción para asegurar la consistencia.
     *
     * @param  array{ name: string, last_name: string, number: int, team_id: int } $data
     * @param  User $user
     * @return Player
     * @throws AuthorizationException
     */
    public function createPlayer(array $data, User $user, ?UploadedFile $photo = null): Player
    {
        $team = Team::with('league')->findOrFail($data['team_id']);

        // Usuarios tipo 1 y 2 pueden agregar jugadores a cualquier equipo
        // Usuarios tipo 3 solo a equipos de ligas que les pertenecen
        if ($user->user_type_id === 3 && $team->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para agregar jugadores a este equipo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return DB::transaction(function () use ($data, $photo): Player {
            $person = Person::create([
                'name'       => $data['name'],
                'last_name'  => $data['last_name'],
                'birth_date' => $data['birth_date'] ?? null,
            ]);

            $player = Player::create([
                'team_id'   => $data['team_id'],
                'person_id' => $person->id,
                'number'    => $data['number'],
                'photo'     => null,
                'is_active' => true,
            ]);

            if ($photo) {
                $photoUrl = $this->mediaStorage->storePlayerPhoto($player->id, $photo);
                $player->update(['photo' => $photoUrl]);
            }

            return $player->load(['person', 'team']);
        });
    }

    /**
     * Actualiza los datos de un jugador (incluyendo fecha de nacimiento y fotografía).
     *
     * @param  int $playerId
     * @param  array<string, mixed> $data
     * @param  User $user
     * @param  UploadedFile|null $photo
     * @return Player
     * @throws AuthorizationException
     */
    public function updatePlayer(int $playerId, array $data, User $user, ?UploadedFile $photo = null): Player
    {
        $player = Player::with(['person', 'team.league'])->findOrFail($playerId);

        if ($user->user_type_id === 3 && $player->team->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para actualizar los jugadores de este equipo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return DB::transaction(function () use ($player, $data, $photo): Player {
            $personUpdates = array_filter([
                'name'       => $data['name'] ?? null,
                'last_name'  => $data['last_name'] ?? null,
            ], static fn ($v) => $v !== null);

            if (array_key_exists('birth_date', $data)) {
                $personUpdates['birth_date'] = $data['birth_date'];
            }

            if (! empty($personUpdates)) {
                $player->person->update($personUpdates);
            }

            $playerUpdates = [];
            if (array_key_exists('number', $data)) {
                $playerUpdates['number'] = $data['number'];
            }
            if ($photo) {
                $playerUpdates['photo'] = $this->mediaStorage->storePlayerPhoto(
                    $player->id,
                    $photo,
                    oldUrl: $player->photo,
                );
            }

            if (! empty($playerUpdates)) {
                $player->update($playerUpdates);
            }

            return $player->fresh(['person', 'team']);
        });
    }
}
