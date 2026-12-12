<?php

namespace App\Models;

use App\Enums\TripPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Trajet d'une ligne un jour donné (matin ou soir). Pointé quand recorded_at est rempli. */
class TransportTrip extends Model
{
    protected $fillable = ['transport_line_id', 'date', 'period'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'period' => TripPeriod::class,
            'recorded_at' => 'datetime',
            'delay_notified_at' => 'datetime',
            'delay_minutes' => 'integer',
        ];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(TransportLine::class, 'transport_line_id');
    }

    public function boardings(): HasMany
    {
        return $this->hasMany(TransportBoarding::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isRecorded(): bool
    {
        return $this->recorded_at !== null;
    }
}
