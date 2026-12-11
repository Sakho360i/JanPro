<?php

namespace App\Models;

use App\Enums\HomeworkKind;
use App\Services\Logbook\LogbookWeek;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une séance du cahier de textes, avec le travail à faire éventuel. */
class LessonEntry extends Model
{
    // classroom_subject_id et created_by ne sont pas assignables en masse :
    // ils viennent de l'affectation vérifiée et de l'utilisateur connecté.
    protected $fillable = ['held_on', 'title', 'content', 'homework_kind', 'homework_due_on', 'homework'];

    protected function casts(): array
    {
        return [
            'held_on' => 'date',
            'homework_due_on' => 'date',
            'homework_kind' => HomeworkKind::class,
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ClassroomSubject::class, 'classroom_subject_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function hasHomework(): bool
    {
        return $this->homework_due_on !== null;
    }

    /** Séance d'une semaine déjà visée par la direction : plus modifiable. */
    public function isLocked(): bool
    {
        $classroomId = $this->assignment?->classroom_id;

        return $classroomId !== null && LogbookVisa::query()
            ->where('classroom_id', $classroomId)
            ->whereDate('week_start', LogbookWeek::start($this->held_on)->toDateString())
            ->exists();
    }

    public function scopeForClassroom(Builder $query, int $classroomId): Builder
    {
        return $query->whereHas('assignment', fn (Builder $q) => $q->where('classroom_id', $classroomId));
    }

    /** Travail à faire dont l'échéance est entre deux dates (incluses). */
    public function scopeHomeworkDueBetween(Builder $query, string $from, string $to): Builder
    {
        return $query->whereNotNull('homework_due_on')
            ->whereDate('homework_due_on', '>=', $from)
            ->whereDate('homework_due_on', '<=', $to);
    }
}
