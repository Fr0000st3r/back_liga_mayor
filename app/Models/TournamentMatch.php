<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentMatch extends Model
{
    protected $fillable = [
        'league_id',
        'tournament_id',
        'stage_id',
        'round',
        'team_local_id',
        'team_visitor_id',
        'local_score',
        'visitor_score',
        'winner_team_id',
        'is_draw',
        'penalty_winner_team_id',
        'venue_id',
        'match_date',
        'status',
        'is_friendly',
    ];

    protected $casts = [
        'stage_id'      => 'integer',
        'round'         => 'integer',
        'local_score'   => 'integer',
        'visitor_score' => 'integer',
        'is_draw'       => 'boolean',
        'is_friendly'   => 'boolean',
        'match_date'    => 'datetime',
    ];

    // Relationships
    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function localTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_local_id');
    }

    public function visitorTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_visitor_id');
    }

    public function winnerTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }
}
