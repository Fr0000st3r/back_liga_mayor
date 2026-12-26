<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stage extends Model
{
    protected $fillable = [
        'tournament_type_id',
        'name',
    ];

    // Relationships
    public function tournamentType(): BelongsTo
    {
        return $this->belongsTo(TournamentType::class);
    }

    public function tournaments(): HasMany
    {
        return $this->hasMany(Tournament::class, 'current_stage_id');
    }
}
