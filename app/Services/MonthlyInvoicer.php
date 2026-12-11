<?php

namespace App\Services;

use App\Models\Fee;
use App\Models\SchoolYear;
use App\Models\Student;
use Illuminate\Support\Carbon;

/**
 * Facturation automatique : crée la mensualité du mois pour chaque élève inscrit
 * dans une classe de l'année en cours. Idempotent : peut être relancé sans doublon.
 */
class MonthlyInvoicer
{
    /** @return array{created:int, existing:int, skipped:bool} */
    public function invoice(Carbon $month): array
    {
        $year = SchoolYear::current();
        $month = $month->copy()->startOfMonth();
        if (! $year || $month->lt($year->starts_on->copy()->startOfMonth()) || $month->gt($year->ends_on)) {
            return ['created' => 0, 'existing' => 0, 'skipped' => true];
        }

        $period = $month->format('Y-m');
        $dueOn = $month->copy()->day(min((int) config('jangpro.fee_due_day'), $month->daysInMonth));
        $created = 0;

        Student::query()
            ->whereHas('classroom', fn ($q) => $q->where('school_year_id', $year->id))
            ->whereDoesntHave('fees', fn ($q) => $q->tuition()->where('period', $period))
            ->with('classroom')
            ->chunkById(200, function ($students) use ($period, $dueOn, &$created) {
                foreach ($students as $student) {
                    $fee = Fee::firstOrCreate(
                        ['student_id' => $student->id, 'kind' => 'mensualite', 'period' => $period],
                        ['amount' => $student->classroom->monthly_fee, 'due_on' => $dueOn],
                    );
                    if ($fee->wasRecentlyCreated) {
                        $created++;
                    }
                }
            });

        $existing = Fee::tuition()->where('period', $period)->count() - $created;

        return ['created' => $created, 'existing' => $existing, 'skipped' => false];
    }
}
