<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = [
        'league_id',
        'name',
        'gender',
        'min_age',
        'max_age',
        'description',
        'is_active',
    ];

    protected $casts = [
        'min_age'   => 'integer',
        'max_age'   => 'integer',
        'is_active' => 'boolean',
    ];

    // Relationships
    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function tournaments(): HasMany
    {
        return $this->hasMany(Tournament::class);
    }
}
