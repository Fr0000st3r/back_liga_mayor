<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Person extends Model
{
    protected $table = 'persons';

    protected $fillable = [
        'user_id',
        'name',
        'last_name',
        'birth_date',
        'gender',
        'phone',
    ];

    protected $casts = [
        'birth_date' => 'date',
    ];

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function player(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Player::class);
    }

    public function players(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Player::class);
    }
}
