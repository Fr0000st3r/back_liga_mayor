<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TournamentType extends Model
{
    protected $fillable = [
        'name',
    ];

    // Relationships
    public function stages(): HasMany
    {
        return $this->hasMany(Stage::class);
    }

    public function tournaments(): HasMany
    {
        return $this->hasMany(Tournament::class);
    }
}
