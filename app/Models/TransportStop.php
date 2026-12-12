<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Arrêt d'une ligne, avec l'heure de passage du matin et de dépôt du soir. */
class TransportStop extends Model
{
    protected $fillable = ['transport_line_id', 'name', 'landmark', 'position', 'morning_time', 'evening_time', 'zone'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'zone' => 'integer'];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(TransportLine::class, 'transport_line_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(TransportSubscription::class);
    }

    /** « 6 h 50 » à partir de « 06:50:00 ». */
    public static function hm(?string $time): string
    {
        if (! $time) {
            return '';
        }
        [$h, $m] = explode(':', $time);

        return (int) $h.' h '.$m;
    }
}
