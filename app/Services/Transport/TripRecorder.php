<?php

namespace App\Services\Transport;

use App\Contracts\MessageGateway;
use App\Enums\BoardingStatus;
use App\Enums\MessageChannel;
use App\Enums\TripPeriod;
use App\Models\Student;
use App\Models\TransportBoarding;
use App\Models\TransportLine;
use App\Models\TransportSubscription;
use App\Models\TransportTrip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pointage dans le bus et alertes aux parents.
 * - Rejouable sans effet de bord : un même envoi (client_uuid) n'est traité qu'une fois.
 * - Un parent est prévenu une seule fois par trajet si son enfant n'est pas monté.
 * - « Bus en retard » : un SMS aux parents des élèves du trajet, pas plus d'un toutes les 15 min.
 */
class TripRecorder
{
    public function __construct(private MessageGateway $messages) {}

    /**
     * Élèves attendus sur un trajet, dans l'ordre de passage aux arrêts, avec leur arrêt (stop_*).
     *
     * @return Collection<int, Student>
     */
    public static function riders(TransportLine $line, Carbon $date, TripPeriod $period): Collection
    {
        $timeColumn = $period === TripPeriod::Matin ? 'morning_time' : 'evening_time';

        return Student::query()
            ->join('transport_subscriptions', 'transport_subscriptions.student_id', '=', 'students.id')
            ->join('transport_stops', 'transport_stops.id', '=', 'transport_subscriptions.transport_stop_id')
            ->where('transport_stops.transport_line_id', $line->id)
            ->whereIn('transport_subscriptions.id', TransportSubscription::query()->activeOn($date)->covering($period)->select('id'))
            ->select('students.id', 'students.first_name', 'students.last_name', 'students.gender', 'students.classroom_id',
                'transport_stops.id as stop_id', 'transport_stops.name as stop_name', "transport_stops.{$timeColumn} as stop_time")
            ->orderBy("transport_stops.{$timeColumn}")->orderBy('transport_stops.position')
            ->orderBy('students.last_name')->orderBy('students.first_name')
            ->get();
    }

    /**
     * @param  array<int|string, string>  $statuses  élève => monte|absent
     * @return array{trip: TransportTrip, boarded:int, absent:int, notified:int, replayed:bool}
     */
    public function record(TransportLine $line, TripPeriod $period, Carbon $date, array $statuses, User $by, ?string $clientUuid = null, ?Carbon $takenAt = null): array
    {
        if ($clientUuid && ($done = TransportTrip::where('client_uuid', $clientUuid)->first())) {
            if ($done->transport_line_id !== $line->id) {
                throw ValidationException::withMessages(['client_uuid' => 'Identifiant de pointage déjà utilisé.']);
            }

            return $this->summary($done, notified: 0, replayed: true);
        }

        $riders = self::riders($line, $date, $period)->keyBy('id');
        $unknown = array_diff(array_map('intval', array_keys($statuses)), $riders->keys()->all());
        if ($unknown !== []) {
            throw ValidationException::withMessages(['statuses' => 'Un élève n\'est pas inscrit sur ce trajet.']);
        }

        $notified = 0;
        $trip = DB::transaction(function () use ($line, $period, $date, $statuses, $by, $clientUuid, $takenAt, $riders, &$notified) {
            $trip = $this->trip($line, $date, $period, lock: true);
            $trip->recorded_by = $by->id;
            $trip->recorded_at = $this->clampTakenAt($takenAt, $date, $period);
            $trip->client_uuid = $clientUuid ?? $trip->client_uuid;
            $trip->save();

            $existing = $trip->boardings()->get()->keyBy('student_id');
            $guardians = Student::whereIn('id', array_keys($statuses))->with('guardians')->get()->keyBy('id');

            foreach ($statuses as $studentId => $value) {
                $boarding = $existing[(int) $studentId] ?? new TransportBoarding(['transport_trip_id' => $trip->id, 'student_id' => (int) $studentId]);
                $boarding->status = BoardingStatus::from($value);
                $boarding->save();

                if ($boarding->status === BoardingStatus::Absent && $boarding->parent_notified_at === null && config('transport.sms_when_absent')
                    && $this->notifyAbsent($guardians[(int) $studentId], $riders[(int) $studentId], $line, $trip)) {
                    $boarding->parent_notified_at = now();
                    $boarding->save();
                    $notified++;
                }
            }

            return $trip;
        });

        return $this->summary($trip, notified: $notified, replayed: false);
    }

    /** Prévient les parents des élèves du trajet d'un retard. Renvoie le nombre de SMS envoyés. */
    public function alertDelay(TransportLine $line, Carbon $date, TripPeriod $period, int $minutes, User $by): int
    {
        return DB::transaction(function () use ($line, $date, $period, $minutes) {
            $trip = $this->trip($line, $date, $period, lock: true);
            $every = (int) config('transport.delay_sms_every_minutes');
            if ($trip->delay_notified_at && $trip->delay_notified_at->gt(now()->subMinutes($every))) {
                throw ValidationException::withMessages(['minutes' => "Les parents ont déjà été prévenus à {$trip->delay_notified_at->format('G \h i')}. Nouvel envoi possible {$every} minutes après."]);
            }

            $riders = self::riders($line, $date, $period);
            $school = config('jangpro.school.name');
            $what = $period === TripPeriod::Matin ? 'Le bus du matin' : 'Le bus du soir';
            $sent = 0;
            $phones = [];
            foreach (Student::whereIn('id', $riders->pluck('id'))->with('guardians')->get() as $student) {
                $phone = $student->primaryGuardian()?->phone;
                if (! $phone || isset($phones[$phone])) {
                    continue; // un seul SMS par famille, même avec plusieurs enfants dans le bus
                }
                $phones[$phone] = true;
                $this->messages->send(MessageChannel::Sms, $phone, sprintf(
                    '%s : %s (%s) a environ %d min de retard aujourd\'hui. Merci de patienter à l\'arrêt.',
                    $school, $what, $line->name, $minutes,
                ), 'transport', $student);
                $sent++;
            }

            $trip->delay_minutes = $minutes;
            $trip->delay_notified_at = now();
            $trip->save();

            return $sent;
        });
    }

    public function trip(TransportLine $line, Carbon $date, TripPeriod $period, bool $lock = false): TransportTrip
    {
        $query = TransportTrip::where('transport_line_id', $line->id)->whereDate('date', $date->toDateString())->where('period', $period->value);
        $trip = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($trip) {
            return $trip;
        }
        $trip = new TransportTrip(['transport_line_id' => $line->id, 'date' => $date->toDateString(), 'period' => $period]);
        $trip->save();

        return $trip;
    }

    private function notifyAbsent(Student $student, Student $rider, TransportLine $line, TransportTrip $trip): bool
    {
        $phone = $student->primaryGuardian()?->phone;
        if (! $phone) {
            return false;
        }
        $body = $trip->period === TripPeriod::Matin
            ? sprintf("%s : %s n'était pas à l'arrêt %s ce matin, le bus (%s) est passé à %s. Pensez à prévenir l'école en cas d'absence.",
                config('jangpro.school.name'), $student->first_name, $rider->stop_name, $line->name, $trip->recorded_at->format('G \h i'))
            : sprintf("%s : %s n'a pas pris le bus du soir (%s) ce %s. Si ce n'est pas prévu, appelez l'école.",
                config('jangpro.school.name'), $student->first_name, $line->name, $trip->date->locale('fr')->isoFormat('dddd D/MM'));

        $this->messages->send(MessageChannel::Sms, $phone, $body, 'transport', $student);

        return true;
    }

    /** L'heure du téléphone n'est retenue que si elle tombe le jour du trajet et pas dans le futur. */
    private function clampTakenAt(?Carbon $takenAt, Carbon $date, TripPeriod $period): Carbon
    {
        $now = Carbon::now();
        if ($takenAt && $takenAt->isSameDay($date) && $takenAt->lte($now)) {
            return $takenAt;
        }

        return $date->isSameDay($now) ? $now : $date->copy()->setTime($period === TripPeriod::Matin ? 7 : 17, 0);
    }

    private function summary(TransportTrip $trip, int $notified, bool $replayed): array
    {
        $counts = $trip->boardings()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'trip' => $trip,
            'boarded' => (int) ($counts[BoardingStatus::Monte->value] ?? 0),
            'absent' => (int) ($counts[BoardingStatus::Absent->value] ?? 0),
            'notified' => $notified,
            'replayed' => $replayed,
        ];
    }
}
