<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    protected $fillable = [
        'league_id',
        'category_id',
        'name',
        'tournament_type_id',
        'current_stage_id',
        'has_return_leg',
        'has_playoffs',
        'playoff_teams_count',
        'playoff_has_return_leg',
        'points_per_win',
        'points_per_draw',
        'points_per_loss',
        'points_per_penalty_win',
        'status',
        'is_active',
    ];

    protected $casts = [
        'tournament_type_id'     => 'integer',
        'current_stage_id'       => 'integer',
        'has_return_leg'         => 'boolean',
        'has_playoffs'           => 'boolean',
        'playoff_teams_count'    => 'integer',
        'playoff_has_return_leg' => 'boolean',
        'points_per_win'         => 'integer',
        'points_per_draw'        => 'integer',
        'points_per_loss'        => 'integer',
        'points_per_penalty_win' => 'integer',
        'is_active'              => 'boolean',
    ];

    // Relationships
    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function tournamentType(): BelongsTo
    {
        return $this->belongsTo(TournamentType::class);
    }

    public function currentStage(): BelongsTo
    {
        return $this->belongsTo(Stage::class, 'current_stage_id');
    }

    public function tournamentTeams(): HasMany
    {
        return $this->hasMany(TournamentTeam::class);
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'tournament_teams')
            ->withPivot('is_active')
            ->withTimestamps();
    }

    public function matches(): HasMany
    {
        return $this->hasMany(TournamentMatch::class);
    }

    public function roundDraws(): HasMany
    {
        return $this->hasMany(TournamentRoundDraw::class);
    }
}
