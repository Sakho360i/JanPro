<?php

namespace App\Services\Attendance;

use App\Contracts\MessageGateway;
use App\Enums\AttendanceStatus;
use App\Enums\MessageChannel;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre l'appel d'une classe et prévient les parents des absents et des retards.
 * Rejouable sans effet de bord : un même envoi (client_uuid) n'est traité qu'une fois,
 * et un parent n'est prévenu qu'une fois par jour pour un enfant.
 */
class AttendanceTaker
{
    public function __construct(private MessageGateway $messages) {}

    /**
     * @param  array<int|string, string>  $statuses  élève => present|absent|retard
     * @return array{session: AttendanceSession, present: int, absent: int, late: int, notified: int, notified_total: int, replayed: bool}
     */
    public function record(Classroom $classroom, User $teacher, Carbon $date, array $statuses, ?string $clientUuid = null, ?Carbon $takenAt = null): array
    {
        if ($clientUuid && ($done = AttendanceSession::where('client_uuid', $clientUuid)->first())) {
            if ($done->classroom_id !== $classroom->id) {
                throw ValidationException::withMessages(['client_uuid' => 'Identifiant d\'appel déjà utilisé.']);
            }

            return $this->summary($done, replayed: true, notified: 0);
        }

        $students = $classroom->students()->with('guardians')->get()->keyBy('id');
        $unknown = array_diff(array_map('intval', array_keys($statuses)), $students->keys()->all());
        if ($unknown !== []) {
            throw ValidationException::withMessages(['statuses' => 'Un élève ne fait pas partie de cette classe.']);
        }

        $notified = 0;
        $session = DB::transaction(function () use ($classroom, $teacher, $date, $statuses, $clientUuid, $takenAt, $students, &$notified) {
            $session = AttendanceSession::where('classroom_id', $classroom->id)->whereDate('date', $date->toDateString())->first()
                ?? new AttendanceSession;
            $session->classroom_id = $classroom->id;
            $session->date = $date->toDateString();
            $session->taken_by = $teacher->id;
            $session->taken_at = $this->clampTakenAt($takenAt, $date);
            $session->client_uuid = $clientUuid;
            $session->save();

            $existing = AttendanceRecord::whereIn('student_id', array_keys($statuses))
                ->whereDate('date', $date->toDateString())->get()->keyBy('student_id');

            foreach ($statuses as $studentId => $value) {
                $record = $existing[(int) $studentId] ?? new AttendanceRecord(['student_id' => (int) $studentId, 'date' => $date->toDateString()]);
                $record->status = AttendanceStatus::from($value);
                $record->attendance_session_id = $session->id;
                $record->recorded_by = $teacher->id;
                $record->save();

                if ($record->status->needsNotice() && $record->parent_notified_at === null
                    && $this->notifyParent($students[(int) $studentId], $record, $classroom, $session)) {
                    $record->parent_notified_at = now();
                    $record->save();
                    $session->notified_count++;
                    $notified++;
                }
            }
            $session->save();

            return $session;
        });

        return $this->summary($session, replayed: false, notified: $notified);
    }

    private function notifyParent(Student $student, AttendanceRecord $record, Classroom $classroom, AttendanceSession $session): bool
    {
        $guardian = $student->primaryGuardian();
        if (! $guardian?->phone) {
            return false;
        }

        $day = $record->date->locale('fr')->isoFormat('dddd D MMMM');
        $what = $record->status === AttendanceStatus::Absent
            ? ($student->gender === 'F' ? 'est absente' : 'est absent')
            : ($student->gender === 'F' ? 'est arrivée en retard' : 'est arrivé en retard');
        $body = sprintf(
            '%s : %s (%s) %s ce %s (appel de %s). Merci de justifier dans JàngPro ou auprès du secrétariat.',
            config('jangpro.school.name'),
            $student->full_name,
            $classroom->name,
            $what,
            $day,
            $session->taken_at->format('G \h i'),
        );

        $this->messages->send(MessageChannel::Sms, $guardian->phone, $body, 'absence', $student);

        return true;
    }

    /** L'heure du téléphone n'est retenue que si elle tombe le jour de l'appel et pas dans le futur. */
    private function clampTakenAt(?Carbon $takenAt, Carbon $date): Carbon
    {
        $now = Carbon::now();
        if ($takenAt && $takenAt->isSameDay($date) && $takenAt->lte($now)) {
            return $takenAt;
        }

        return $date->isSameDay($now) ? $now : $date->copy()->setTime(8, 0);
    }

    private function summary(AttendanceSession $session, bool $replayed, int $notified): array
    {
        $counts = $session->records()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'session' => $session,
            'present' => (int) ($counts[AttendanceStatus::Present->value] ?? 0),
            'absent' => (int) ($counts[AttendanceStatus::Absent->value] ?? 0),
            'late' => (int) ($counts[AttendanceStatus::Retard->value] ?? 0),
            'notified' => $notified,                     // prévenus par cet envoi
            'notified_total' => $session->notified_count, // prévenus dans la journée pour cette classe
            'replayed' => $replayed,
        ];
    }
}
