<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use HasFactory;

    protected $fillable = ['matricule', 'first_name', 'last_name', 'birth_date', 'gender', 'classroom_id', 'enrolled_on'];

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'enrolled_on' => 'date'];
    }

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class)->withPivot('relationship', 'is_primary');
    }

    public function fees(): HasMany
    {
        return $this->hasMany(Fee::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    /** Tuteur à contacter en priorité (principal, sinon le premier). */
    public function primaryGuardian(): ?Guardian
    {
        return $this->guardians->sortByDesc(fn (Guardian $g) => (int) $g->pivot->is_primary)->first();
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function canteenSubscriptions(): HasMany
    {
        return $this->hasMany(CanteenSubscription::class);
    }

    public function canteenMeals(): HasMany
    {
        return $this->hasMany(CanteenMeal::class);
    }

    public function transportSubscriptions(): HasMany
    {
        return $this->hasMany(TransportSubscription::class);
    }

    public function transportBoardings(): HasMany
    {
        return $this->hasMany(TransportBoarding::class);
    }

    /**
     * Restreint la requête aux élèves que l'utilisateur a le droit de voir.
     * À utiliser pour toute liste d'élèves, en plus de la policy sur chaque fiche.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            Role::Admin, Role::Secretariat => $query,
            Role::Enseignant => $query->whereIn(
                'classroom_id',
                $user->classrooms()->select('classrooms.id')
            ),
            Role::Parent => $query->whereHas(
                'guardians',
                fn (Builder $g) => $g->where('guardians.user_id', $user->id)
            ),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
