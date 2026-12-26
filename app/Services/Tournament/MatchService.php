<?php

namespace App\Services\Tournament;

use App\Models\Stage;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

class MatchService
{
    public const MAX_MATCHES_PER_ROUND_PER_TEAM = 2;

    /**
     * Crea un partido amistoso dentro de un torneo.
     * No genera puntaje ni métricas en tabla general y no bloquea el cierre de jornadas.
     *
     * @param  int $tournamentId
     * @param  array{ team_local_id: int, team_visitor_id: int, round: int } $data
     * @param  User $user
     * @return TournamentMatch
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function createFriendlyMatch(int $tournamentId, array $data, User $user): TournamentMatch
    {
        $tournament = Tournament::with(['league', 'teams'])->findOrFail($tournamentId);

        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para crear partidos en este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        $localId = (int) $data['team_local_id'];
        $visitorId = (int) $data['team_visitor_id'];
        $round = (int) $data['round'];

        if ($localId === $visitorId) {
            throw new InvalidArgumentException('El equipo local y el visitante deben ser distintos.');
        }

        if ($round < 1) {
            throw new InvalidArgumentException('La jornada debe ser un número mayor o igual a 1.');
        }

        $enrolledIds = $tournament->teams()->pluck('teams.id')->map(fn ($id) => (int) $id)->all();
        if (! in_array($localId, $enrolledIds, true) || ! in_array($visitorId, $enrolledIds, true)) {
            throw new InvalidArgumentException('Ambos equipos deben estar inscritos en el torneo.');
        }

        // Validación estricta: máximo 2 partidos por equipo por jornada (oficiales + amistosos combinados)
        foreach ([$localId, $visitorId] as $teamId) {
            $matchesInRound = TournamentMatch::where('tournament_id', $tournament->id)
                ->where('round', $round)
                ->where(function ($query) use ($teamId) {
                    $query->where('team_local_id', $teamId)
                        ->orWhere('team_visitor_id', $teamId);
                })
                ->count();

            if ($matchesInRound >= self::MAX_MATCHES_PER_ROUND_PER_TEAM) {
                $teamName = $tournament->teams->firstWhere('id', $teamId)?->name ?? "Equipo #{$teamId}";
                throw new InvalidArgumentException(
                    "El equipo {$teamName} ya tiene el máximo de " . self::MAX_MATCHES_PER_ROUND_PER_TEAM . " partidos en la Jornada {$round} (contando partidos oficiales y amistosos)."
                );
            }
        }

        $regularStageId = Stage::where('tournament_type_id', $tournament->tournament_type_id)
            ->where('name', 'like', '%Fase Regular%')
            ->value('id') ?? $tournament->current_stage_id;

        $match = TournamentMatch::create([
            'league_id'       => $tournament->league_id,
            'tournament_id'   => $tournament->id,
            'stage_id'        => $regularStageId,
            'round'           => $round,
            'team_local_id'   => $localId,
            'team_visitor_id' => $visitorId,
            'local_score'     => null,
            'visitor_score'   => null,
            'winner_team_id'  => null,
            'is_draw'         => false,
            'status'          => 'pending',
            'is_friendly'     => true,
        ]);

        return $match->load(['localTeam', 'visitorTeam', 'tournament', 'stage']);
    }

    /**
     * Registra o actualiza el marcador final de un partido y determina el ganador/empate.
     *
     * @param  int   $matchId
     * @param  array{ local_score: int, visitor_score: int, penalty_winner_team_id?: int|null } $data
     * @param  User  $user
     * @return TournamentMatch
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function recordScore(int $matchId, array $data, User $user): TournamentMatch
    {
        $match = TournamentMatch::with(['tournament.league', 'localTeam', 'visitorTeam'])->findOrFail($matchId);

        // Validación de permisos según el tipo de usuario
        if ($user->user_type_id === 3 && $match->tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para registrar el marcador de este partido.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        $localScore = (int) $data['local_score'];
        $visitorScore = (int) $data['visitor_score'];

        $winnerTeamId = null;
        $isDraw = false;
        $penaltyWinnerTeamId = null;

        if ($localScore > $visitorScore) {
            $winnerTeamId = $match->team_local_id;
        } elseif ($visitorScore > $localScore) {
            $winnerTeamId = $match->team_visitor_id;
        } else {
            $isDraw = true;
            if (! empty($data['penalty_winner_team_id'])) {
                $candidateId = (int) $data['penalty_winner_team_id'];
                if ($candidateId !== (int) $match->team_local_id && $candidateId !== (int) $match->team_visitor_id) {
                    throw new InvalidArgumentException('El ganador en penales debe ser uno de los dos equipos del partido.');
                }
                $penaltyWinnerTeamId = $candidateId;
            }
        }

        $match->update([
            'local_score'            => $localScore,
            'visitor_score'          => $visitorScore,
            'winner_team_id'         => $winnerTeamId,
            'is_draw'                => $isDraw,
            'penalty_winner_team_id' => $penaltyWinnerTeamId,
            'status'                 => 'finished',
        ]);

        return $match->load(['localTeam', 'visitorTeam', 'winnerTeam', 'tournament', 'venue']);
    }
}
