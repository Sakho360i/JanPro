<?php

namespace App\Services\Canteen;

use App\Enums\FeeKind;
use App\Models\CanteenSubscription;
use App\Models\Fee;
use App\Models\SchoolYear;
use App\Models\Student;
use Illuminate\Support\Carbon;

/**
 * Facturation du forfait cantine : une somme due « cantine » par élève inscrit
 * et par mois, au tarif de son cycle (config/cantine.php). Le forfait est payé
 * comme une mensualité (guichet, Wave, Orange Money, relances). Idempotent.
 */
class CanteenInvoicer
{
    public static function priceFor(Student $student): int
    {
        $cycle = $student->classroom?->cycle;
        $cycle = is_object($cycle) ? $cycle->value : $cycle;

        return (int) config("cantine.monthly_price.{$cycle}", config('cantine.monthly_price.elementaire'));
    }

    /** @return array{created:int, existing:int, skipped:bool} */
    public function invoice(Carbon $month): array
    {
        $year = SchoolYear::current();
        $month = $month->copy()->startOfMonth();
        if (! $year || $month->lt($year->starts_on->copy()->startOfMonth()) || $month->gt($year->ends_on)) {
            return ['created' => 0, 'existing' => 0, 'skipped' => true];
        }

        $created = 0;
        $existing = 0;
        Student::query()
            ->whereHas('classroom', fn ($q) => $q->where('school_year_id', $year->id))
            ->whereHas('canteenSubscriptions', fn ($q) => $q->overlapping($month, $month->copy()->endOfMonth()))
            ->with('classroom')
            ->chunkById(200, function ($students) use ($month, &$created, &$existing) {
                foreach ($students as $student) {
                    $this->invoiceStudent($student, $month) ? $created++ : $existing++;
                }
            });

        return ['created' => $created, 'existing' => $existing, 'skipped' => false];
    }

    /** Crée le forfait du mois pour un élève s'il n'existe pas. Renvoie true s'il vient d'être créé. */
    public function invoiceStudent(Student $student, Carbon $month): bool
    {
        $month = $month->copy()->startOfMonth();
        $fee = Fee::query()->ofKind(FeeKind::Cantine)
            ->where('student_id', $student->id)->where('period', $month->format('Y-m'))->first();
        if ($fee) {
            return false;
        }

        $fee = new Fee([
            'student_id' => $student->id,
            'period' => $month->format('Y-m'),
            'amount' => self::priceFor($student),
            'due_on' => $month->copy()->day(min((int) config('jangpro.fee_due_day'), $month->daysInMonth)),
        ]);
        $fee->kind = FeeKind::Cantine;
        $fee->save();

        return true;
    }

    /** Montant du forfait d'un mois pour un élève, s'il a déjà été facturé. */
    public static function feeFor(Student $student, Carbon $month): ?Fee
    {
        return Fee::query()->ofKind(FeeKind::Cantine)->withSum('payments', 'amount')
            ->where('student_id', $student->id)->where('period', $month->format('Y-m'))->first();
    }

    /** Vrai si l'élève a une inscription qui couvre au moins un jour du mois. */
    public static function subscribedDuring(Student $student, Carbon $month): bool
    {
        return CanteenSubscription::where('student_id', $student->id)
            ->overlapping($month->copy()->startOfMonth(), $month->copy()->endOfMonth())->exists();
    }
}
