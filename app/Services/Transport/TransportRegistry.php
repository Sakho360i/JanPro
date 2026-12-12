<?php

namespace App\Services\Transport;

use App\Enums\TransportDirection;
use App\Models\Student;
use App\Models\TransportLine;
use App\Models\TransportStop;
use App\Models\TransportSubscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inscriptions au transport : une seule inscription ouverte (en cours ou à venir) par
 * élève, et pas plus d'élèves sur une ligne que de places dans son véhicule.
 * Les parents s'inscrivent ou arrêtent à partir du mois suivant ; l'école choisit la date.
 */
class TransportRegistry
{
    public function __construct(private TransportInvoicer $invoicer) {}

    public function openSubscription(Student $student, Carbon $today): ?TransportSubscription
    {
        return $student->transportSubscriptions()->open($today)->orderBy('starts_on')->first();
    }

    public function parentEffectiveDate(Carbon $today): Carbon
    {
        return config('transport.parent_changes_next_month')
            ? $today->copy()->addMonthNoOverflow()->startOfMonth()
            : $today->copy()->startOfDay();
    }

    /** Places prises sur la ligne à partir d'une date (inscriptions en cours ou à venir à cette date). */
    public static function seatsTaken(TransportLine $line, Carbon $from): int
    {
        return TransportSubscription::onLine($line->id)->open($from)->count();
    }

    /** @return array<int, int> ligne => élèves inscrits ce jour-là */
    public static function ridersPerLine(Carbon $day): array
    {
        return TransportSubscription::activeOn($day)
            ->join('transport_stops', 'transport_stops.id', '=', 'transport_subscriptions.transport_stop_id')
            ->groupBy('transport_stops.transport_line_id')
            ->selectRaw('transport_stops.transport_line_id as line_id, count(*) as n')
            ->pluck('n', 'line_id')->map(fn ($n) => (int) $n)->all();
    }

    public function subscribe(Student $student, TransportStop $stop, TransportDirection $direction, Carbon $startsOn, User $by, Carbon $today): TransportSubscription
    {
        return DB::transaction(function () use ($student, $stop, $direction, $startsOn, $by, $today) {
            Student::whereKey($student->id)->lockForUpdate()->first();
            $line = TransportLine::with('vehicle')->lockForUpdate()->findOrFail($stop->transport_line_id);

            if ($this->openSubscription($student, $today)) {
                throw ValidationException::withMessages(['student' => "{$student->full_name} est déjà inscrit(e) au transport."]);
            }
            if (! $line->is_active) {
                throw ValidationException::withMessages(['stop' => "La ligne {$line->name} n'est pas en service."]);
            }
            $capacity = $line->capacity();
            if ($capacity > 0 && self::seatsTaken($line, $startsOn) >= $capacity) {
                throw ValidationException::withMessages(['stop' => "La ligne {$line->name} est complète ({$capacity} places). Choisissez une autre ligne ou contactez le secrétariat."]);
            }

            $sub = new TransportSubscription([
                'student_id' => $student->id,
                'transport_stop_id' => $stop->id,
                'direction' => $direction,
                'starts_on' => $startsOn->toDateString(),
            ]);
            $sub->created_by = $by->id;
            $sub->save();
            $sub->setRelation('stop', $stop);

            if (config('transport.bill_started_month') && $startsOn->isSameMonth($today)) {
                $this->invoicer->invoiceSubscription($sub, $today);
            }

            return $sub;
        });
    }

    /** Arrête l'inscription : dernier jour de transport = $lastDay (inclus). */
    public function stop(TransportSubscription $sub, Carbon $lastDay, User $by): TransportSubscription
    {
        if ($lastDay->lt($sub->starts_on)) {
            $sub->delete(); // pas encore commencée : annulée

            return $sub;
        }
        $sub->ends_on = $lastDay->toDateString();
        $sub->ended_by = $by->id;
        $sub->save();

        return $sub;
    }
}
