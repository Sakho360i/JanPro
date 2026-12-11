<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inscription d'un élève à la cantine, active du starts_on au ends_on inclus
 * (ends_on nul = jusqu'à nouvel ordre). Auteurs non assignables en masse.
 */
class CanteenSubscription extends Model
{
    protected $fillable = ['student_id', 'starts_on', 'ends_on', 'allergies'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActiveOn(CarbonInterface $day): bool
    {
        return $this->starts_on->lte($day) && ($this->ends_on === null || $this->ends_on->gte($day));
    }

    /** Inscriptions actives un jour donné. */
    public function scopeActiveOn(Builder $query, CarbonInterface $day): Builder
    {
        $d = $day->toDateString();

        return $query->whereDate('starts_on', '<=', $d)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $d));
    }

    /** Inscriptions qui couvrent au moins un jour de la période [from, to]. */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->whereDate('starts_on', '<=', $to->toDateString())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from->toDateString()));
    }

    /** Inscriptions en cours ou à venir (pas encore terminées). */
    public function scopeOpen(Builder $query, CarbonInterface $today): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today->toDateString()));
    }
}
