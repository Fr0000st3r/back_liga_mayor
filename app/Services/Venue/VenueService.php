<?php

namespace App\Services\Venue;

use App\Models\League;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class VenueService
{
    /**
     * Obtiene las sedes de la liga del usuario o de una liga específica.
     *
     * @param  User $user
     * @param  int|null $leagueId
     * @return Collection<int, Venue>
     * @throws AuthorizationException
     */
    public function getVenues(User $user, ?int $leagueId = null): Collection
    {
        $targetLeagueId = $leagueId ?? $user->league?->id;

        if (! $targetLeagueId && in_array($user->user_type_id, [1, 2], true)) {
            return Venue::with('league')->get();
        }

        if (! $targetLeagueId) {
            return new Collection();
        }

        $league = League::findOrFail($targetLeagueId);

        if ($user->user_type_id === 3 && $league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar las sedes de esta liga.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return Venue::where('league_id', $targetLeagueId)->get();
    }

    /**
     * Obtiene la sede de la liga del usuario autenticado.
     *
     * @param  User $user
     * @return Venue|null
     */
    public function getMyVenue(User $user): ?Venue
    {
        $leagueId = $user->league?->id;

        if (! $leagueId) {
            return null;
        }

        return Venue::where('league_id', $leagueId)->first();
    }

    /**
     * Crea o sobreescribe la sede (venue) de la liga (1 Sede por Liga).
     *
     * @param  array{ address: string, location_url?: string|null, league_id?: int|null } $data
     * @param  User $user
     * @param  int|null $leagueId
     * @return Venue
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function createVenue(array $data, User $user, ?int $leagueId = null): Venue
    {
        $targetLeagueId = $leagueId ?? $data['league_id'] ?? $user->league?->id;

        if (! $targetLeagueId) {
            throw new InvalidArgumentException('No se encontró una liga asociada a tu cuenta para registrar la sede.');
        }

        $league = League::findOrFail($targetLeagueId);

        // Usuarios tipo 1 y 2 pueden agregar sedes a cualquier liga
        // Usuarios tipo 3 solo a ligas donde son propietarios
        if ($user->user_type_id === 3 && $league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para agregar una sede a esta liga.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return Venue::updateOrCreate(
            ['league_id' => $league->id],
            [
                'address'      => $data['address'],
                'location_url' => $data['location_url'] ?? null,
                'is_active'    => true,
            ]
        );
    }
}
