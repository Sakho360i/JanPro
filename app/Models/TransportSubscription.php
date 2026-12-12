<?php

namespace App\Models;

use App\Enums\TransportDirection;
use App\Enums\TripPeriod;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inscription d'un élève au transport, à un arrêt, active du starts_on au ends_on
 * inclus (ends_on nul = jusqu'à nouvel ordre). Auteurs non assignables en masse.
 */
class TransportSubscription extends Model
{
    protected $fillable = ['student_id', 'transport_stop_id', 'direction', 'starts_on', 'ends_on'];

    protected $attributes = ['direction' => 'aller_retour'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'direction' => TransportDirection::class];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(TransportStop::class, 'transport_stop_id');
    }

    public function isActiveOn(CarbonInterface $day): bool
    {
        return $this->starts_on->lte($day) && ($this->ends_on === null || $this->ends_on->gte($day));
    }

    public function scopeActiveOn(Builder $query, CarbonInterface $day): Builder
    {
        $d = $day->toDateString();

        return $query->whereDate('transport_subscriptions.starts_on', '<=', $d)
            ->where(fn ($q) => $q->whereNull('transport_subscriptions.ends_on')->orWhereDate('transport_subscriptions.ends_on', '>=', $d));
    }

    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->whereDate('transport_subscriptions.starts_on', '<=', $to->toDateString())
            ->where(fn ($q) => $q->whereNull('transport_subscriptions.ends_on')->orWhereDate('transport_subscriptions.ends_on', '>=', $from->toDateString()));
    }

    /** Inscriptions en cours ou à venir. */
    public function scopeOpen(Builder $query, CarbonInterface $today): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('transport_subscriptions.ends_on')->orWhereDate('transport_subscriptions.ends_on', '>=', $today->toDateString()));
    }

    public function scopeCovering(Builder $query, TripPeriod $period): Builder
    {
        return $query->whereIn('transport_subscriptions.direction', TransportDirection::valuesCovering($period));
    }

    public function scopeOnLine(Builder $query, int $lineId): Builder
    {
        return $query->whereIn('transport_subscriptions.transport_stop_id', TransportStop::where('transport_line_id', $lineId)->select('id'));
    }
}
