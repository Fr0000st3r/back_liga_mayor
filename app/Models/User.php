<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = [
        'user_type_id',
        'name',
        'email',
        'password',
        'is_active',
        'first_login_at',
        'last_seen_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified'  => 'datetime',
        'is_active'       => 'boolean',
        'password'        => 'hashed',
        'first_login_at'  => 'datetime',
        'last_seen_at'    => 'datetime',
    ];

    // Relationships
    public function userType(): BelongsTo
    {
        return $this->belongsTo(UserType::class);
    }

    public function person(): HasOne
    {
        return $this->hasOne(Person::class);
    }

    public function league(): HasOne
    {
        return $this->hasOne(League::class, 'owner_id');
    }

    public function ownedLeagues(): HasMany
    {
        return $this->hasMany(League::class, 'owner_id');
    }

    public function leagueMembers(): HasMany
    {
        return $this->hasMany(LeagueMember::class);
    }
}
