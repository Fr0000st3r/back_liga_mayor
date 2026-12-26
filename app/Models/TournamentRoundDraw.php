<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentRoundDraw extends Model
{
    protected $fillable = [
        'tournament_id',
        'team_id',
        'round',
    ];

    protected $casts = [
        'tournament_id' => 'integer',
        'team_id'       => 'integer',
        'round'         => 'integer',
    ];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
