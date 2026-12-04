<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A platform user of the OysterChecks web app (CRO, MLRO, BU manager, ...).
 * Authenticates against the API with Sanctum bearer tokens.
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /** Failed sign-ins before the account is locked, and for how long. */
    public const MAX_FAILED_LOGINS = 5;

    public const LOCK_MINUTES = 15;

    public function inbox(): HasMany
    {
        return $this->hasMany(UserNotification::class)->latest('id');
    }

    /** Role scope: "bu" users only see records of their own business unit. */
    public function isBuScoped(): bool
    {
        return config("oyster.roles.{$this->role}.scope") === 'bu';
    }

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mfa_enabled' => 'boolean',
            'active' => 'boolean',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function getRoleLabelAttribute(): string
    {
        return config("oyster.roles.{$this->role}.label", $this->role);
    }

    public function getPermissionsAttribute(): array
    {
        return config("oyster.roles.{$this->role}.permissions", []);
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    public function getIsLockedAttribute(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function getInitialsAttribute(): string
    {
        return initials($this->name);
    }
}
