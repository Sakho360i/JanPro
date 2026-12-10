<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Appel d'une classe pour une journée. Les champs sont fixés par AttendanceTaker, jamais par formulaire. */
class AttendanceSession extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['date' => 'date', 'taken_at' => 'datetime', 'notified_count' => 'integer'];
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }
}
