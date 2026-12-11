<?php

namespace App\Services\Canteen;

use App\Models\CanteenSubscription;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inscriptions à la cantine : une seule inscription ouverte (en cours ou à venir)
 * par élève. Les parents s'inscrivent ou arrêtent à partir du mois suivant ;
 * la direction et le secrétariat choisissent la date.
 */
class CanteenRegistry
{
    public function __construct(private CanteenInvoicer $invoicer) {}

    public function openSubscription(Student $student, Carbon $today): ?CanteenSubscription
    {
        return $student->canteenSubscriptions()->open($today)->orderBy('starts_on')->first();
    }

    /** Premier jour où un changement demandé par un parent prend effet. */
    public function parentEffectiveDate(Carbon $today): Carbon
    {
        return config('cantine.parent_changes_next_month')
            ? $today->copy()->addMonthNoOverflow()->startOfMonth()
            : $today->copy()->startOfDay();
    }

    public function subscribe(Student $student, Carbon $startsOn, ?string $allergies, User $by, Carbon $today): CanteenSubscription
    {
        return DB::transaction(function () use ($student, $startsOn, $allergies, $by, $today) {
            Student::whereKey($student->id)->lockForUpdate()->first();
            if ($this->openSubscription($student, $today)) {
                throw ValidationException::withMessages(['student' => "{$student->full_name} est déjà inscrit(e) à la cantine."]);
            }

            $sub = new CanteenSubscription([
                'student_id' => $student->id,
                'starts_on' => $startsOn->toDateString(),
                'allergies' => $allergies !== null && trim($allergies) !== '' ? trim($allergies) : null,
            ]);
            $sub->created_by = $by->id;
            $sub->save();

            // Démarrage dans le mois en cours : le forfait du mois est dû tout de suite.
            if (config('cantine.bill_started_month') && $startsOn->isSameMonth($today)) {
                $student->loadMissing('classroom');
                $this->invoicer->invoiceStudent($student, $today);
            }

            return $sub;
        });
    }

    /** Arrête l'inscription : dernier jour de cantine = $lastDay (inclus). */
    public function stop(CanteenSubscription $sub, Carbon $lastDay, User $by): CanteenSubscription
    {
        if ($lastDay->lt($sub->starts_on)) {
            // Inscription pas encore commencée : on l'annule purement et simplement.
            $sub->delete();

            return $sub;
        }

        $sub->ends_on = $lastDay->toDateString();
        $sub->ended_by = $by->id;
        $sub->save();

        return $sub;
    }

    public function updateAllergies(CanteenSubscription $sub, ?string $allergies): void
    {
        $sub->allergies = $allergies !== null && trim($allergies) !== '' ? trim($allergies) : null;
        $sub->save();
    }
}
