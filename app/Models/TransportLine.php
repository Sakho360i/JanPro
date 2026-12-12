<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Ligne de bus : un circuit d'arrêts fait le matin (vers l'école) et le soir (retour).
 * L'accompagnateur (attendant_id) pointe les élèves ; il n'est pas assignable en masse.
 */
class TransportLine extends Model
{
    protected $fillable = ['name', 'vehicle_id', 'driver_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class, 'vehicle_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(TransportDriver::class, 'driver_id');
    }

    public function attendant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attendant_id');
    }

    public function stops(): HasMany
    {
        return $this->hasMany(TransportStop::class)->orderBy('position');
    }

    public function subscriptions(): HasManyThrough
    {
        return $this->hasManyThrough(TransportSubscription::class, TransportStop::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(TransportTrip::class);
    }

    public function capacity(): int
    {
        return (int) ($this->vehicle?->capacity ?? 0);
    }

    /** Lignes que l'utilisateur peut pointer : toutes pour l'école, les siennes pour un accompagnateur. */
    public function scopeManageableBy(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            Role::Admin, Role::Secretariat => $query,
            Role::Accompagnateur => $query->where('attendant_id', $user->id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function isManageableBy(User $user): bool
    {
        return $user->isStaff() || ($user->role === Role::Accompagnateur && $this->attendant_id === $user->id);
    }
}
