<?php

namespace Database\Seeders;

use App\Enums\AttendanceStatus;
use App\Enums\FeeKind;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\AttendanceRecord;
use App\Models\CanteenMeal;
use App\Models\CanteenMenu;
use App\Models\CanteenSubscription;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Services\Canteen\CanteenCalendar;
use App\Services\Canteen\CanteenInvoicer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Cantine FICTIVE (à lancer après DemoSchoolSeeder) : menus de la semaine passée,
 * en cours et suivante, ~30 % des élèves inscrits (plus à l'élémentaire), forfaits
 * facturés depuis la rentrée, repas pointés ce mois-ci. Awa Ndiaye est inscrite
 * avec une allergie à l'arachide.
 */
class DemoCanteenSeeder extends Seeder
{
    /** Plats sénégalais classiques : [entrée, plat, dessert, allergènes]. */
    private const MENUS = [
        [null, 'Thiéboudienne au poisson', 'Banane', 'poisson'],
        ['Salade de crudités', 'Yassa poulet et riz', 'Orange', null],
        [null, 'Mafé de bœuf et riz', 'Thiakry', 'arachide, lait'],
        ['Avocat', 'Thiou au poulet', 'Pastèque', null],
        [null, 'Domoda et riz', 'Lakh', 'arachide, lait'],
        [null, 'Thiébou yapp', 'Mangue', null],
        ['Salade de haricots', 'Soupou kandia', 'Banane', 'poisson'],
        [null, 'Poulet DG et alloco', 'Orange', null],
        [null, 'Riz au poisson (ceebu jën)', 'Thiakry', 'poisson, lait'],
        ['Carottes râpées', 'Couscous de mil au poulet', 'Pastèque', null],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Les données de démonstration sont interdites en production.');
        }

        $year = SchoolYear::current();
        if (! $year) {
            throw new RuntimeException('Lancez DemoSchoolSeeder avant DemoCanteenSeeder.');
        }
        mt_srand(2026_12);
        $today = Carbon::today();
        $staff = User::where('role', Role::Secretariat)->orderBy('id')->first();

        DB::transaction(function () use ($year, $today, $staff) {
            $this->seedMenus($today, $staff);
            $subs = $this->seedSubscriptions($year, $staff);
            $this->seedFees($subs, $year, $today, $staff);
            $this->seedMeals($subs, $today, $staff);
        });
    }

    private function seedMenus(Carbon $today, ?User $staff): void
    {
        $monday = CanteenCalendar::weekStart($today)->subWeek();
        $i = 0;
        for ($w = 0; $w < 3; $w++) {
            foreach (CanteenCalendar::serviceDays($monday->copy()->addWeeks($w)) as $day) {
                [$starter, $main, $dessert, $allergens] = self::MENUS[$i++ % count(self::MENUS)];
                $menu = new CanteenMenu(['date' => $day->toDateString(), 'starter' => $starter, 'main' => $main, 'dessert' => $dessert, 'allergens' => $allergens]);
                $menu->updated_by = $staff?->id;
                $menu->save();
            }
        }
    }

    /** @return Collection<int, CanteenSubscription> */
    private function seedSubscriptions(SchoolYear $year, ?User $staff)
    {
        $rate = ['elementaire' => 45, 'college' => 25, 'lycee' => 12];
        $allergies = ['Arachide', 'Poisson et fruits de mer', 'Lait (intolérance)', 'Œufs'];
        $subs = collect();

        $students = Student::with('classroom')->whereHas('classroom', fn ($q) => $q->where('school_year_id', $year->id))->get();
        foreach ($students as $student) {
            $isAwa = $student->first_name === 'Awa' && $student->last_name === 'Ndiaye';
            $cycle = $student->classroom->cycle->value;
            if (! $isAwa && mt_rand(1, 100) > $rate[$cycle]) {
                continue;
            }

            // La plupart depuis la rentrée, quelques-uns depuis novembre ou décembre.
            $r = mt_rand(1, 100);
            $start = $isAwa || $r <= 80 ? $year->starts_on->copy() : ($r <= 92 ? $year->starts_on->copy()->addMonthNoOverflow()->startOfMonth() : $year->starts_on->copy()->addMonthsNoOverflow(2)->startOfMonth());
            $sub = new CanteenSubscription([
                'student_id' => $student->id,
                'starts_on' => $start->toDateString(),
                'allergies' => $isAwa ? 'Arachide' : (mt_rand(1, 100) <= 6 ? $allergies[array_rand($allergies)] : null),
            ]);
            $sub->created_by = $staff?->id;
            $sub->save();
            $sub->setRelation('student', $student);
            $subs->push($sub);
        }

        return $subs;
    }

    /** Forfaits depuis la rentrée. Payés comme la mensualité du même mois, sinon impayés. */
    private function seedFees($subs, SchoolYear $year, Carbon $today, ?User $staff): void
    {
        $dueDay = (int) config('jangpro.fee_due_day');
        foreach ($subs as $sub) {
            for ($m = $sub->starts_on->copy()->startOfMonth(); $m->lte($today) && $m->lte($year->ends_on); $m->addMonth()) {
                $period = $m->format('Y-m');
                $fee = new Fee([
                    'student_id' => $sub->student_id,
                    'period' => $period,
                    'amount' => CanteenInvoicer::priceFor($sub->student),
                    'due_on' => $m->copy()->day($dueDay)->toDateString(),
                ]);
                $fee->kind = FeeKind::Cantine;
                $fee->save();

                $tuition = Fee::tuition()->where('student_id', $sub->student_id)->where('period', $period)->withSum('payments', 'amount')->first();
                $tuitionPayment = $tuition?->payments()->latest('paid_at')->first();
                if (! $tuition || ! $tuition->isPaid() || ! $tuitionPayment) {
                    continue;
                }

                // Payé en même temps que la mensualité, par le même moyen.
                $payment = new Payment([
                    'fee_id' => $fee->id,
                    'amount' => $fee->amount,
                    'method' => $tuitionPayment->method,
                    'reference' => $tuitionPayment->reference,
                    'paid_at' => $tuitionPayment->paid_at,
                ]);
                $payment->recorded_by = $tuitionPayment->method === PaymentMethod::Especes ? $staff?->id : null;
                $payment->save();
            }
        }
    }

    /** Repas pointés depuis le 1er du mois ; aujourd'hui, seule la moitié des classes est pointée. */
    private function seedMeals($subs, Carbon $today, ?User $staff): void
    {
        $absent = AttendanceRecord::where('status', AttendanceStatus::Absent)
            ->whereDate('date', '>=', $today->copy()->startOfMonth()->toDateString())
            ->get()->map(fn ($r) => $r->student_id.'|'.$r->date->toDateString())->flip();

        $rows = [];
        $now = now();
        for ($d = $today->copy()->startOfMonth(); $d->lte($today); $d->addDay()) {
            if (! CanteenCalendar::isServiceDay($d)) {
                continue;
            }
            foreach ($subs as $sub) {
                if (! $sub->isActiveOn($d) || isset($absent[$sub->student_id.'|'.$d->toDateString()])) {
                    continue;
                }
                if ($d->isSameDay($today) && $sub->student->classroom_id % 2 === 0) {
                    continue; // pointage du jour en cours
                }
                if (mt_rand(1, 100) <= 4) {
                    continue; // repas non pris
                }
                $rows[] = ['student_id' => $sub->student_id, 'date' => $d->format('Y-m-d H:i:s'), 'served_by' => $staff?->id, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            CanteenMeal::insert($chunk);
        }
    }
}
