<?php

namespace App\Models;

use App\Services\Timetable\Timetable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une heure de cours dans la semaine type d'une classe. */
class TimetableSlot extends Model
{
    // Tout est rempli par TimetablePlanner, qui vérifie les conflits : rien d'assignable en masse.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'period' => 'integer'];
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function scopeOfYear(Builder $query, ?SchoolYear $year): Builder
    {
        return $query->where('school_year_id', $year?->id);
    }

    public function scopeAt(Builder $query, int $weekday, int $period): Builder
    {
        return $query->where('weekday', $weekday)->where('period', $period);
    }

    /** Ex. « lundi de 8 h à 9 h ». */
    public function moment(): string
    {
        return Timetable::describe($this->weekday, $this->period);
    }
}
