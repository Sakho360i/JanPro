<?php

namespace App\Services\Timetable;

use App\Enums\Role;
use App\Models\Classroom;
use App\Models\Room;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Place et retire des séances dans l'emploi du temps d'une classe en refusant
 * les conflits : un enseignant ou une salle ne peut pas être à deux endroits
 * sur le même créneau. Les index uniques de la table sont le dernier rempart.
 */
class TimetablePlanner
{
    /**
     * Créneaux couverts par une séance de $duration heures commençant à $period.
     *
     * @return list<int>
     *
     * @throws ValidationException
     */
    public function periodsFor(int $weekday, int $period, int $duration): array
    {
        if (! Timetable::isOpen($weekday, $period)) {
            throw ValidationException::withMessages(['creneau' => 'Ce créneau n\'est pas un horaire de cours.']);
        }
        $periods = [$period];
        while (count($periods) < $duration) {
            $next = Timetable::next($weekday, end($periods));
            if ($next === null) {
                throw ValidationException::withMessages(['duree' => 'Une séance de '.$duration.' heures ne tient pas dans cette demi-journée.']);
            }
            $periods[] = $next;
        }

        return $periods;
    }

    /**
     * Enseignants et salles déjà pris ailleurs sur ces créneaux, avec la classe qui les occupe.
     *
     * @param  list<int>  $periods
     * @return array{teachers: array<int, string>, rooms: array<int, string>}
     */
    public function busy(Classroom $classroom, int $weekday, array $periods): array
    {
        $others = TimetableSlot::where('school_year_id', $classroom->school_year_id)
            ->where('weekday', $weekday)->whereIn('period', $periods)
            ->where('classroom_id', '!=', $classroom->id)
            ->with('classroom:id,name')->get();

        return [
            'teachers' => $others->whereNotNull('teacher_id')->mapWithKeys(fn ($s) => [$s->teacher_id => $s->classroom->name])->all(),
            'rooms' => $others->whereNotNull('room_id')->mapWithKeys(fn ($s) => [$s->room_id => $s->classroom->name])->all(),
        ];
    }

    /**
     * Messages de conflit, en français, pour une séance envisagée.
     *
     * @param  list<int>  $periods
     * @return list<string>
     */
    public function conflicts(Classroom $classroom, int $weekday, array $periods, ?User $teacher, ?Room $room): array
    {
        if (! $teacher && ! $room) {
            return [];
        }
        $clashes = TimetableSlot::where('school_year_id', $classroom->school_year_id)
            ->where('weekday', $weekday)->whereIn('period', $periods)
            ->where('classroom_id', '!=', $classroom->id)
            ->where(fn ($q) => $q->when($teacher, fn ($w) => $w->orWhere('teacher_id', $teacher->id))
                ->when($room, fn ($w) => $w->orWhere('room_id', $room->id)))
            ->with('classroom:id,name')->orderBy('period')->get();

        $messages = [];
        foreach ($clashes as $s) {
            if ($teacher && $s->teacher_id === $teacher->id) {
                $messages[] = $teacher->name.' a déjà cours en '.$s->classroom->name.' le '.$s->moment().'.';
            }
            if ($room && $s->room_id === $room->id) {
                $messages[] = 'La salle « '.$room->name.' » est déjà occupée par la '.$s->classroom->name.' le '.$s->moment().'.';
            }
        }

        return $messages;
    }

    /**
     * Place une séance (remplace ce qui occupait ces créneaux dans la classe).
     *
     * @throws ValidationException
     */
    public function place(Classroom $classroom, int $weekday, int $period, int $duration, Subject $subject, ?User $teacher, ?Room $room, ?User $by = null): void
    {
        $duration = max(1, min($duration, (int) config('emplois.max_duration', 2)));
        $periods = $this->periodsFor($weekday, $period, $duration);

        if ($teacher && $teacher->role !== Role::Enseignant) {
            throw ValidationException::withMessages(['enseignant' => 'Choisissez un compte enseignant.']);
        }
        if (! $classroom->subjects()->whereKey($subject->id)->exists()) {
            throw ValidationException::withMessages(['matiere' => 'Cette matière n\'est pas enseignée en '.$classroom->name.'.']);
        }
        if ($messages = $this->conflicts($classroom, $weekday, $periods, $teacher, $room)) {
            throw ValidationException::withMessages(['creneau' => $messages]);
        }

        try {
            DB::transaction(function () use ($classroom, $weekday, $periods, $subject, $teacher, $room, $by) {
                foreach ($periods as $p) {
                    $slot = TimetableSlot::where('classroom_id', $classroom->id)->at($weekday, $p)->first() ?? new TimetableSlot;
                    $slot->school_year_id = $classroom->school_year_id;
                    $slot->classroom_id = $classroom->id;
                    $slot->weekday = $weekday;
                    $slot->period = $p;
                    $slot->subject_id = $subject->id;
                    $slot->teacher_id = $teacher?->id;
                    $slot->room_id = $room?->id;
                    $slot->updated_by = $by?->id;
                    $slot->save();
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Deux saisies simultanées : l'autre a gagné.
            throw ValidationException::withMessages(['creneau' => 'Ce créneau vient d\'être modifié par quelqu\'un d\'autre. Rechargez la page et réessayez.']);
        }
    }

    public function remove(Classroom $classroom, int $weekday, int $period): bool
    {
        return TimetableSlot::where('classroom_id', $classroom->id)->at($weekday, $period)->delete() > 0;
    }
}
