<?php

namespace App\Services\Tournament;

use App\Models\Stage;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class StandingsService
{
    /**
     * Calcula la tabla general de posiciones para la Fase Regular de un torneo.
     *
     * @param  int  $tournamentId
     * @param  User $user
     * @return array{
     *     tournament: array,
     *     total_teams: int,
     *     standings: array<int, array>
     * }
     * @throws AuthorizationException
     */
    public function getStandings(int $tournamentId, User $user): array
    {
        $tournament = Tournament::with(['league', 'category', 'tournamentType', 'currentStage', 'teams'])->findOrFail($tournamentId);

        // Validación de permisos según tipo de usuario
        if ($user->user_type_id === 3 && $tournament->league->owner_id !== $user->id) {
            throw new AuthorizationException('No tienes permisos para consultar la tabla de posiciones de este torneo.');
        }

        if (! in_array($user->user_type_id, [1, 2, 3], true)) {
            throw new AuthorizationException('No tienes permisos para realizar esta acción.');
        }

        // Obtener el ID de la etapa Fase Regular
        $regularStageId = Stage::where('tournament_type_id', $tournament->tournament_type_id)
            ->where('name', 'like', '%Fase Regular%')
            ->value('id');

        // Partidos oficiales finalizados de la Fase Regular (excluye amistosos)
        $matchesQuery = TournamentMatch::where('tournament_id', $tournamentId)
            ->where('status', 'finished')
            ->where('is_friendly', false);

        if ($regularStageId) {
            $matchesQuery->where(function ($query) use ($regularStageId) {
                $query->where('stage_id', $regularStageId)
                    ->orWhereNull('stage_id');
            });
        }

        $matches = $matchesQuery->get();

        // Inicializar la tabla para todos los equipos inscritos
        $table = [];
        foreach ($tournament->teams as $team) {
            $table[$team->id] = [
                'team_id'             => $team->id,
                'team_name'           => $team->name,
                'team_logo'           => $team->logo_url,
                'team_logo_variants'  => $team->logo_variants,
                'team_dominant_color' => $team->dominant_color,
                'played'              => 0,
                'won'             => 0,
                'drawn'           => 0,
                'lost'            => 0,
                'goals_for'       => 0,
                'goals_against'   => 0,
                'goal_difference' => 0,
                'points'          => 0,
                'effectiveness'   => 0.0,
            ];
        }

        $ptsWin = $tournament->points_per_win ?? 3;
        $ptsDraw = $tournament->points_per_draw ?? 1;
        $ptsLoss = $tournament->points_per_loss ?? 0;
        $ptsPenaltyWin = $tournament->points_per_penalty_win ?? 0;

        foreach ($matches as $match) {
            $locId = $match->team_local_id;
            $visId = $match->team_visitor_id;

            if (! isset($table[$locId]) || ! isset($table[$visId])) {
                continue;
            }

            $locScore = (int) $match->local_score;
            $visScore = (int) $match->visitor_score;

            $table[$locId]['played']++;
            $table[$visId]['played']++;

            $table[$locId]['goals_for'] += $locScore;
            $table[$locId]['goals_against'] += $visScore;

            $table[$visId]['goals_for'] += $visScore;
            $table[$visId]['goals_against'] += $locScore;

            if ($match->is_draw) {
                $table[$locId]['drawn']++;
                $table[$visId]['drawn']++;
                $table[$locId]['points'] += $ptsDraw;
                $table[$visId]['points'] += $ptsDraw;
                if ($ptsPenaltyWin > 0 && $match->penalty_winner_team_id && isset($table[$match->penalty_winner_team_id])) {
                    $table[$match->penalty_winner_team_id]['points'] += $ptsPenaltyWin;
                }
            } elseif ($match->winner_team_id === $locId) {
                $table[$locId]['won']++;
                $table[$visId]['lost']++;
                $table[$locId]['points'] += $ptsWin;
                $table[$visId]['points'] += $ptsLoss;
            } else {
                $table[$visId]['won']++;
                $table[$locId]['lost']++;
                $table[$visId]['points'] += $ptsWin;
                $table[$locId]['points'] += $ptsLoss;
            }
        }

        // Calcular Diferencia de Goles y Porcentaje de Efectividad
        foreach ($table as &$row) {
            $row['goal_difference'] = $row['goals_for'] - $row['goals_against'];
            $maxPossiblePoints = $row['played'] * max($ptsWin, $ptsDraw + $ptsPenaltyWin);
            $row['effectiveness'] = $maxPossiblePoints > 0
                ? round(($row['points'] / $maxPossiblePoints) * 100, 2)
                : 0.0;
        }
        unset($row);

        // Criterio de desempate oficial: Puntos DESC, Diferencia de Goles DESC, Goles a Favor DESC, Partidos Ganados DESC
        $standings = array_values($table);
        usort($standings, function ($a, $b) {
            if ($b['points'] !== $a['points']) {
                return $b['points'] <=> $a['points'];
            }
            if ($b['goal_difference'] !== $a['goal_difference']) {
                return $b['goal_difference'] <=> $a['goal_difference'];
            }
            if ($b['goals_for'] !== $a['goals_for']) {
                return $b['goals_for'] <=> $a['goals_for'];
            }
            return $b['won'] <=> $a['won'];
        });

        // Asignar posición y bandera de clasificado a liguilla
        $playoffTeamsCount = (int) ($tournament->playoff_teams_count ?? 0);
        $hasPlayoffs = (bool) $tournament->has_playoffs;

        foreach ($standings as $index => &$row) {
            $position = $index + 1;
            $row['position'] = $position;
            $row['is_qualified_for_playoffs'] = ($hasPlayoffs && $playoffTeamsCount > 0 && $position <= $playoffTeamsCount);
        }
        unset($row);

        return [
            'tournament' => [
                'id'                     => $tournament->id,
                'name'                   => $tournament->name,
                'status'                 => $tournament->status,
                'has_playoffs'           => $hasPlayoffs,
                'playoff_teams_count'    => $playoffTeamsCount,
                'playoff_has_return_leg' => (bool) $tournament->playoff_has_return_leg,
                'current_stage'          => $tournament->currentStage ? [
                    'id'   => $tournament->currentStage->id,
                    'name' => $tournament->currentStage->name,
                ] : null,
            ],
            'total_teams' => count($standings),
            'standings'   => $standings,
        ];
    }
}
