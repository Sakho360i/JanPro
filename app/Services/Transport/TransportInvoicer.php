<?php

namespace App\Services\Transport;

use App\Enums\FeeKind;
use App\Enums\TransportDirection;
use App\Models\Fee;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\TransportSubscription;
use Illuminate\Support\Carbon;

/**
 * Forfait transport : une somme due « transport » par élève inscrit et par mois, au
 * tarif de la zone de son arrêt (config/transport.php), réduit pour un aller ou un
 * retour seul. Payé comme la mensualité (guichet, Wave, Orange Money, relances). Idempotent.
 */
class TransportInvoicer
{
    public static function price(int $zone, TransportDirection $direction): int
    {
        $prices = config('transport.monthly_price');
        $full = (int) ($prices[$zone] ?? $prices[max(array_keys($prices))]);
        if ($direction === TransportDirection::AllerRetour) {
            return $full;
        }

        return (int) (round($full * (int) config('transport.one_way_percent') / 100 / 500) * 500);
    }

    public static function priceFor(TransportSubscription $sub): int
    {
        $sub->loadMissing('stop');

        return self::price((int) $sub->stop->zone, $sub->direction);
    }

    /** @return array{created:int, existing:int, skipped:bool} */
    public function invoice(Carbon $month): array
    {
        $year = SchoolYear::current();
        $month = $month->copy()->startOfMonth();
        if (! $year || $month->lt($year->starts_on->copy()->startOfMonth()) || $month->gt($year->ends_on)) {
            return ['created' => 0, 'existing' => 0, 'skipped' => true];
        }

        $end = $month->copy()->endOfMonth();
        $already = Fee::ofKind(FeeKind::Transport)->where('period', $month->format('Y-m'))->pluck('student_id')->flip();
        $created = 0;
        $existing = 0;

        TransportSubscription::query()->overlapping($month, $end)
            ->whereHas('student.classroom', fn ($q) => $q->where('school_year_id', $year->id))
            ->with('stop')->orderBy('starts_on')
            ->chunkById(500, function ($subs) use ($month, $already, &$created, &$existing) {
                foreach ($subs as $sub) {
                    if (isset($already[$sub->student_id])) {
                        $existing++;

                        continue;
                    }
                    $this->createFee($sub, $month);
                    $already[$sub->student_id] = true;
                    $created++;
                }
            });

        return ['created' => $created, 'existing' => $existing, 'skipped' => false];
    }

    /** Crée le forfait du mois pour cette inscription s'il n'existe pas. Renvoie true s'il vient d'être créé. */
    public function invoiceSubscription(TransportSubscription $sub, Carbon $month): bool
    {
        $month = $month->copy()->startOfMonth();
        $exists = Fee::ofKind(FeeKind::Transport)->where('student_id', $sub->student_id)->where('period', $month->format('Y-m'))->exists();
        if ($exists) {
            return false;
        }
        $this->createFee($sub, $month);

        return true;
    }

    private function createFee(TransportSubscription $sub, Carbon $month): Fee
    {
        $fee = new Fee([
            'student_id' => $sub->student_id,
            'period' => $month->format('Y-m'),
            'amount' => self::priceFor($sub),
            'due_on' => $month->copy()->day(min((int) config('jangpro.fee_due_day'), $month->daysInMonth)),
        ]);
        $fee->kind = FeeKind::Transport;
        $fee->save();

        return $fee;
    }

    public static function feeFor(Student $student, Carbon $month): ?Fee
    {
        return Fee::ofKind(FeeKind::Transport)->withSum('payments', 'amount')
            ->where('student_id', $student->id)->where('period', $month->format('Y-m'))->first();
    }
}
