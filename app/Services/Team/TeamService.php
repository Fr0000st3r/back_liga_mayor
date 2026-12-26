<?php

namespace App\Services\Team;

use App\Jobs\GenerateTeamLogoJob;
use App\Models\League;
use App\Models\Team;
use App\Models\User;
use App\Services\AI\TeamLogoGeneratorService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class TeamService
{
    /**
     * Obtiene los equipos de la liga del usuario o de una liga específica.
     *
     * @param  User $user
     * @param  int|null $leagueId
     * @return Collection<int, Team>
     * @throws AuthorizationException
     */
    public function getTeams(User $user, ?int $leagueId = null): Collection
    {
        $targetLeagueId = $leagueId ?? $user->league?->id;

        if (! $targetLeagueId && in_array($user->user_type_id, [1, 2], true)) {
            return Team::with('league')->get();
        }

        if (! $targetLeagueId) {
            return new Collection();
        }

        $league = League::findOrFail($targetLeagueId);

        if ($user->user_type_id === 3 && $league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar los equipos de esta liga.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return Team::where('league_id', $targetLeagueId)->get();
    }

    /**
     * Obtiene los equipos de una liga específica (retrocompatibilidad).
     *
     * @param  int $leagueId
     * @param  User $user
     * @return Collection<int, Team>
     * @throws AuthorizationException
     */
    public function getTeamsByLeague(int $leagueId, User $user): Collection
    {
        return $this->getTeams($user, $leagueId);
    }

    /**
     * Crea un nuevo equipo asociado a una liga previa verificación de permisos
     * y despacha la generación de su escudo con IA en segundo plano.
     *
     * @param  array{ name: string, league_id?: int|null } $data
     * @param  User $user
     * @param  int|null $leagueId
     * @return Team
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function createTeam(array $data, User $user, ?int $leagueId = null): Team
    {
        $targetLeagueId = $leagueId ?? $data['league_id'] ?? $user->league?->id;

        if (! $targetLeagueId) {
            throw new InvalidArgumentException('No se encontró una liga asociada a tu cuenta para registrar el equipo.');
        }

        $league = League::findOrFail($targetLeagueId);

        // Usuarios tipo 1 y 2 pueden crear equipos en cualquier liga
        // Usuarios tipo 3 solo pueden crear equipos en ligas que les pertenecen
        if ($user->user_type_id === 3 && $league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para agregar equipos a esta liga.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        $team = Team::create([
            'league_id' => $league->id,
            'name'      => $data['name'],
            'logo_url'  => null,
            'is_active' => true,
        ]);

        // Despacha la generación del escudo con IA en segundo plano
        GenerateTeamLogoJob::dispatch($team);

        return $team;
    }

    /**
     * Regenera el escudo con IA de un equipo existente.
     *
     * @param  int   $teamId
     * @param  User  $user
     * @param  TeamLogoGeneratorService $logoService
     * @return Team
     * @throws AuthorizationException
     */
    public function regenerateTeamLogo(int $teamId, User $user, TeamLogoGeneratorService $logoService): Team
    {
        $team = Team::with('league')->findOrFail($teamId);

        if ($user->user_type_id === 3 && $team->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para modificar este equipo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        $logoService->generateAndStoreLogo($team);

        return $team->fresh();
    }
}
