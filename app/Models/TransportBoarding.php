<?php

namespace App\Models;

use App\Enums\BoardingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Statut d'un élève pour un trajet : monté dans le bus ou absent à l'arrêt. */
class TransportBoarding extends Model
{
    protected $fillable = ['transport_trip_id', 'student_id', 'status'];

    protected function casts(): array
    {
        return ['status' => BoardingStatus::class, 'parent_notified_at' => 'datetime'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(TransportTrip::class, 'transport_trip_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
