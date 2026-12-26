<?php

namespace App\Services\Tournament;

use App\Models\Category;
use App\Models\League;
use App\Models\Stage;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class TournamentService
{
    public function __construct(
        private readonly FixtureService $fixtureService,
    ) {}

    /**
     * Crea un nuevo torneo asociado a una categoría y liga previa verificación de permisos.
     *
     * @param  array{
     *     category_id: int,
     *     name: string,
     *     tournament_type_id: int,
     *     current_stage_id?: int|null,
     *     has_return_leg?: bool,
     *     has_playoffs?: bool,
     *     playoff_teams_count?: int|null,
     *     playoff_has_return_leg?: bool,
     *     points_per_win?: int,
     *     points_per_draw?: int,
     *     points_per_loss?: int,
     *     points_per_penalty_win?: int,
     * } $data
     * @param  User $user
     * @return Tournament
     * @throws AuthorizationException
     */
    public function createTournament(array $data, User $user): Tournament
    {
        $category = Category::with('league')->findOrFail($data['category_id']);

        // Validación de permisos de usuario
        if ($user->user_type_id === 3 && $category->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para crear torneos en esta categoría/liga.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        $typeId = (int) $data['tournament_type_id'];
        $isKnockout = ($typeId === 1);
        $hasPlayoffs = $isKnockout ? false : (bool) ($data['has_playoffs'] ?? false);

        // Si no se especifica etapa inicial, se asigna la primera etapa del tipo de torneo (ej: Registro e Inscripción)
        $currentStageId = $data['current_stage_id'] ?? Stage::where('tournament_type_id', $typeId)->orderBy('id')->value('id');

        return Tournament::create([
            'league_id'              => $category->league_id,
            'category_id'            => $category->id,
            'name'                   => $data['name'],
            'tournament_type_id'     => $typeId,
            'current_stage_id'       => $currentStageId,
            'has_return_leg'         => (bool) ($data['has_return_leg'] ?? false),
            'has_playoffs'           => $hasPlayoffs,
            'playoff_teams_count'    => $hasPlayoffs ? ($data['playoff_teams_count'] ?? null) : null,
            'playoff_has_return_leg' => $hasPlayoffs ? (bool) ($data['playoff_has_return_leg'] ?? false) : false,
            'points_per_win'         => $data['points_per_win'] ?? 3,
            'points_per_draw'        => $data['points_per_draw'] ?? 1,
            'points_per_loss'        => $data['points_per_loss'] ?? 0,
            'points_per_penalty_win' => $data['points_per_penalty_win'] ?? 0,
            'status'                 => 'draft',
            'is_active'              => true,
        ])->load(['league', 'category', 'tournamentType', 'currentStage']);
    }

    /**
     * Obtiene el listado de torneos de la liga del usuario o de una liga específica.
     *
     * @param  User $user
     * @param  int|null $leagueId
     * @return Collection<int, Tournament>
     * @throws AuthorizationException
     */
    public function getTournaments(User $user, ?int $leagueId = null): Collection
    {
        $targetLeagueId = $leagueId ?? $user->league?->id;

        if (! $targetLeagueId && in_array($user->user_type_id, [1, 2], true)) {
            return Tournament::with(['league', 'category', 'tournamentType', 'currentStage', 'teams'])->get();
        }

        if (! $targetLeagueId) {
            return new Collection();
        }

        $league = League::findOrFail($targetLeagueId);

        if ($user->user_type_id === 3 && $league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar los torneos de esta liga.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return Tournament::with(['category', 'tournamentType', 'currentStage', 'teams'])
            ->where('league_id', $targetLeagueId)
            ->get();
    }

    /**
     * Obtiene el listado de torneos de una liga específica (retrocompatibilidad).
     *
     * @param  int $leagueId
     * @param  User $user
     * @return Collection<int, Tournament>
     * @throws AuthorizationException
     */
    public function getTournamentsByLeague(int $leagueId, User $user): Collection
    {
        return $this->getTournaments($user, $leagueId);
    }

    /**
     * Obtiene los detalles de un torneo específico.
     *
     * @param  int $tournamentId
     * @param  User $user
     * @return Tournament
     * @throws AuthorizationException
     */
    public function getTournamentById(int $tournamentId, User $user): Tournament
    {
        $tournament = Tournament::with(['league', 'category', 'tournamentType', 'currentStage', 'teams'])->findOrFail($tournamentId);

        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return $tournament;
    }

    /**
     * Agrega uno o varios equipos a un torneo.
     *
     * @param  int $tournamentId
     * @param  array<int> $teamIds
     * @param  User $user
     * @param  string|null $pastRoundsStrategy
     * @return Tournament
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function addTeamsToTournament(int $tournamentId, array $teamIds, User $user, ?string $pastRoundsStrategy = null): Tournament
    {
        $tournament = Tournament::with(['league', 'currentStage', 'teams'])->findOrFail($tournamentId);

        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para agregar equipos a este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        // Validación de estado del torneo
        if (in_array($tournament->status, ['finished', 'cancelled'], true)) {
            throw new InvalidArgumentException('No se pueden agregar equipos a un torneo que ya se encuentra finalizado o cancelado.');
        }

        // Validación de etapa (si ya está en liguilla o fase eliminatoria)
        $stageName = $tournament->currentStage?->name ?? '';
        $isPlayoffsStage = (bool) preg_match('/(liguilla|cuartos|semifinal|final|eliminatoria)/i', $stageName);
        if ($isPlayoffsStage) {
            throw new InvalidArgumentException('No se pueden agregar equipos cuando el torneo ya se encuentra en fase final o liguilla.');
        }

        // Validamos que los equipos pertenezcan a la misma liga del torneo
        $invalidTeams = Team::whereIn('id', $teamIds)
            ->where('league_id', '!=', $tournament->league_id)
            ->exists();

        if ($invalidTeams) {
            throw new InvalidArgumentException('Uno o más equipos no pertenecen a la liga correspondiente al torneo.');
        }

        // Identificamos los equipos que realmente son nuevos
        $existingTeamIds = $tournament->teams->pluck('id')->all();
        $newTeamIds = array_values(array_diff($teamIds, $existingTeamIds));

        if (empty($newTeamIds)) {
            throw new InvalidArgumentException('Los equipos especificados ya se encuentran inscritos en este torneo.');
        }

        // Si el torneo ya comenzó (in_progress), se debe especificar la estrategia para jornadas pasadas
        if ($tournament->status === 'in_progress') {
            if (empty($pastRoundsStrategy) || ! in_array($pastRoundsStrategy, ['pending_matches', 'loss_points'], true)) {
                throw new InvalidArgumentException('El torneo ya está en progreso. Debes especificar la estrategia para las jornadas pasadas (past_rounds_strategy: pending_matches o loss_points).');
            }

            // Validación de avance del torneo para permitir jornada doble:
            // Solo disponible hasta 2 jornadas antes de la mitad del torneo.
            if ($pastRoundsStrategy === 'pending_matches') {
                $lastFinishedRound = (int) ($tournament->matches()->where('status', 'finished')->max('round') ?? 0);
                $totalRounds = (int) ($tournament->matches()->max('round') ?? 0);

                if ($totalRounds > 0) {
                    $halfRound = (int) ceil($totalRounds / 2);
                    $maxAllowedRoundForDouble = $halfRound - 2;

                    if ($lastFinishedRound > $maxAllowedRoundForDouble) {
                        throw new InvalidArgumentException("La opción de generar partidos con jornada doble solo está disponible hasta 2 jornadas antes de la mitad del torneo (hasta la jornada {$maxAllowedRoundForDouble}). En la jornada actual ({$lastFinishedRound}), solo se pueden agregar equipos con partidos perdidos (loss_points).");
                    }
                }
            }

            // Asocia los nuevos equipos al torneo
            $tournament->teams()->syncWithoutDetaching($newTeamIds);

            // Recalcula el rol de juegos restante y partidos pendientes
            $this->fixtureService->recalculateFutureRounds($tournament, $newTeamIds, $pastRoundsStrategy);
        } else {
            // Torneo en borrador (draft): solo asocia los equipos
            $tournament->teams()->syncWithoutDetaching($newTeamIds);
        }

        return $tournament->load(['league', 'category', 'tournamentType', 'currentStage', 'teams']);
    }

    /**
     * Actualiza las reglas permitidas de un torneo (nombre, modalidad y clasificados a liguilla).
     *
     * @param  int $tournamentId
     * @param  array{
     *     name?: string,
     *     has_return_leg?: bool,
     *     has_playoffs?: bool,
     *     playoff_teams_count?: int|null,
     *     playoff_has_return_leg?: bool,
     * } $data
     * @param  User $user
     * @return Tournament
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function updateTournament(int $tournamentId, array $data, User $user): Tournament
    {
        $tournament = Tournament::with(['league', 'category', 'tournamentType', 'currentStage', 'teams'])
            ->findOrFail($tournamentId);

        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para modificar este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        if (in_array($tournament->status, ['completed', 'finished', 'cancelled'], true)) {
            throw new InvalidArgumentException('No se pueden modificar las reglas de un torneo finalizado o cancelado.');
        }

        $stageName = $tournament->currentStage?->name ?? '';
        $isPlayoffsStage = (bool) preg_match('/(liguilla|cuartos|semifinal|final|eliminatoria)/i', $stageName);

        $ruleKeys = ['has_return_leg', 'has_playoffs', 'playoff_teams_count', 'playoff_has_return_leg'];
        $touchesPlayoffOrModality = ! empty(array_intersect(array_keys($data), $ruleKeys));

        if ($isPlayoffsStage && $touchesPlayoffOrModality) {
            throw new InvalidArgumentException('No se pueden modificar la modalidad ni los clasificados a liguilla cuando el torneo ya se encuentra en fase de liguilla.');
        }

        $isKnockout = ($tournament->tournament_type_id === 1);
        $updates = [];

        if (array_key_exists('name', $data)) {
            $updates['name'] = $data['name'];
        }

        if (! $isPlayoffsStage) {
            if (array_key_exists('has_return_leg', $data)) {
                $updates['has_return_leg'] = (bool) $data['has_return_leg'];
            }

            if (! $isKnockout) {
                $hasPlayoffs = array_key_exists('has_playoffs', $data)
                    ? (bool) $data['has_playoffs']
                    : (bool) $tournament->has_playoffs;

                if (array_key_exists('has_playoffs', $data)) {
                    $updates['has_playoffs'] = $hasPlayoffs;
                }

                if ($hasPlayoffs) {
                    $playoffTeamsCount = array_key_exists('playoff_teams_count', $data)
                        ? $data['playoff_teams_count']
                        : $tournament->playoff_teams_count;

                    if (empty($playoffTeamsCount)) {
                        throw new InvalidArgumentException('Debes especificar el número de clasificados a liguilla (2, 4, 8 o 16).');
                    }

                    if (array_key_exists('playoff_teams_count', $data)) {
                        $updates['playoff_teams_count'] = (int) $playoffTeamsCount;
                    }

                    if (array_key_exists('playoff_has_return_leg', $data)) {
                        $updates['playoff_has_return_leg'] = (bool) $data['playoff_has_return_leg'];
                    }
                } else {
                    $updates['playoff_teams_count'] = null;
                    $updates['playoff_has_return_leg'] = false;
                }
            }
        }

        if (! empty($updates)) {
            $tournament->update($updates);
        }

        return $tournament->fresh(['league', 'category', 'tournamentType', 'currentStage', 'teams']);
    }

    /**
     * Obtiene el listado de equipos inscritos en un torneo.
     *
     * @param  int $tournamentId
     * @param  User $user
     * @return Collection<int, Team>
     * @throws AuthorizationException
     */
    public function getTournamentTeams(int $tournamentId, User $user): Collection
    {
        $tournament = Tournament::with('league')->findOrFail($tournamentId);

        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar los equipos de este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        return $tournament->teams;
    }

    /**
     * Obtiene el catálogo de tipos de torneo con sus etapas disponibles.
     *
     * @return Collection<int, TournamentType>
     */
    public function getTournamentTypes(): Collection
    {
        return TournamentType::with('stages')->get();
    }
}
