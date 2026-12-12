<?php

namespace Database\Seeders;

use App\Enums\AttendanceStatus;
use App\Enums\BoardingStatus;
use App\Enums\FeeKind;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\TransportDirection;
use App\Enums\TripPeriod;
use App\Models\AttendanceRecord;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\TransportDriver;
use App\Models\TransportLine;
use App\Models\TransportStop;
use App\Models\TransportSubscription;
use App\Models\TransportTrip;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Services\Transport\TransportCalendar;
use App\Services\Transport\TransportInvoicer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Transport FICTIF (à lancer après DemoSchoolSeeder) : 6 lignes de bus dans les quartiers
 * de Thiès (12 au-delà de 1 000 élèves), véhicules, chauffeurs, un accompagnateur par ligne
 * (accompagnateur@copak.test pour la ligne 1), ~13 % des élèves inscrits, forfaits depuis la
 * rentrée, trajets pointés depuis le 1er du mois. Awa et Ibou Ndiaye prennent la ligne 1.
 * Aujourd'hui : trajets du matin pointés (sauf une ligne), un retard signalé, soir à faire.
 */
class DemoTransportSeeder extends Seeder
{
    /** [ligne, [[arrêt, repère, minutes avant 7 h 45, zone], …]] */
    private const LINES = [
        ['Ligne 1 · Médina Fall', [['Médina Fall marché', 'devant la pharmacie', 50, 3], ['Thiès None', 'rond-point', 42, 3], ['Nguinth', 'mosquée', 33, 2], ['Cité Ballabey', 'boulangerie', 24, 2], ['Escale', 'gare routière', 12, 1]]],
        ['Ligne 2 · Cité Lamy', [['Cité Lamy', 'terrain de foot', 45, 2], ['Cité Malick Sy', 'école Malick Sy', 36, 2], ['Grand Thiès', 'station Total', 26, 2], ['Randoulène', 'marché', 15, 1]]],
        ['Ligne 3 · Keur Mame El Hadji', [['Keur Mame El Hadji', 'poste de santé', 55, 3], ['Silmang', 'carrefour', 44, 3], ['Diakhao', 'église', 32, 2], ['Som', 'ancienne gare', 20, 1], ['Hersent', 'lycée Malick Sy', 10, 1]]],
        ['Ligne 4 · Mbour 1-2-3', [['Mbour 3', 'cité des enseignants', 40, 2], ['Mbour 2', 'boutique Diop', 32, 2], ['Mbour 1', 'pharmacie Mbour', 24, 1], ['Ouest Foire', 'stade Lat Dior', 14, 1]]],
        ['Ligne 5 · Fahu', [['Fahu', 'école Fahu', 48, 3], ['Takhikao', 'puits', 38, 2], ['Sampathé', 'marché', 27, 2], ['Kawsara', 'mosquée', 16, 1]]],
        ['Ligne 6 · Cité Sénévers', [['Cité Sénévers', 'entrée de la cité', 42, 2], ['Cité Niakh', 'terminus bus', 34, 2], ['Diamaguène', 'marché', 22, 1], ['Aiglon', 'pharmacie', 12, 1]]],
        ['Ligne 7 · Pognène', [['Pognène', 'case des tout-petits', 50, 3], ['Darou Salam', 'mosquée', 38, 2], ['Moussanté', 'forage', 26, 2], ['Dixième', 'rond-point', 14, 1]]],
        ['Ligne 8 · Cité ouvrière', [['Cité ouvrière', 'stade', 40, 2], ['Thialy', 'marché', 30, 2], ['Nguinth Grand Standing', 'boutique', 20, 1]]],
        ['Ligne 9 · Cité SONATEL', [['Cité SONATEL', 'parc', 44, 2], ['Cité Lamine Guèye', 'école', 33, 2], ['Kawsara 2', 'puits', 20, 1]]],
        ['Ligne 10 · Thiès Ouest', [['Thiès Ouest', 'école primaire', 48, 3], ['Cité Fayçal', 'mosquée', 36, 2], ['Médina Fall 2', 'marché', 24, 2]]],
        ['Ligne 11 · Bayal', [['Bayal', 'forage', 52, 3], ['Keur Issa', 'boutique', 40, 3], ['Cité Ballabey 2', 'terrain', 25, 2]]],
        ['Ligne 12 · Nord Foire', [['Nord Foire', 'garage', 46, 3], ['Mbambara', 'école', 34, 2], ['Grand Thiès 2', 'pharmacie', 20, 1]]],
    ];

    private const VEHICLES = [['Car 35 places', 35], ['Car 30 places', 30], ['Car 35 places', 35], ['Minibus 25 places', 25], ['Car 35 places', 35], ['Minibus 30 places', 30]];

    private const DRIVERS = ['Modou Fall', 'Ousmane Sarr', 'Ibrahima Diouf', 'Cheikh Ba', 'Abdou Kane', 'Mamadou Ndour', 'Pape Diagne', 'Saliou Faye', 'Assane Mbaye', 'Lamine Sène', 'Babacar Gueye', 'Moustapha Cissé'];

    private const ATTENDANTS = ['Mme Diop (bus 1)', 'Mme Faye (bus 2)', 'M. Ndiaye (bus 3)', 'Mme Sow (bus 4)', 'Mme Mbengue (bus 5)', 'M. Thiaw (bus 6)', 'Mme Dieng (bus 7)', 'Mme Sall (bus 8)', 'M. Gaye (bus 9)', 'Mme Ka (bus 10)', 'Mme Seck (bus 11)', 'M. Niang (bus 12)'];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Les données de démonstration sont interdites en production.');
        }
        $year = SchoolYear::current();
        if (! $year) {
            throw new RuntimeException('Lancez DemoSchoolSeeder avant DemoTransportSeeder.');
        }
        mt_srand(2026_12_12);
        $today = Carbon::today();
        $password = env('DEMO_PASSWORD') ?: 'demo-copak-2026';
        $staff = User::where('role', Role::Secretariat)->orderBy('id')->first();
        $students = Student::with('classroom')->whereHas('classroom', fn ($q) => $q->where('school_year_id', $year->id))->get();
        $lineCount = $students->count() > 1000 ? 12 : 6;

        DB::transaction(function () use ($year, $today, $password, $staff, $students, $lineCount) {
            $lines = $this->seedLines($today, $password, $lineCount);
            $subs = $this->seedSubscriptions($lines, $students, $year, $staff);
            $this->seedFees($subs, $year, $today, $staff);
            $this->seedTrips($lines, $subs, $today);
        });
    }

    private function seedLines(Carbon $today, string $password, int $count)
    {
        $lines = collect();
        for ($i = 0; $i < $count; $i++) {
            [$vName, $cap] = self::VEHICLES[$i % count(self::VEHICLES)];
            $vehicle = TransportVehicle::create([
                'plate' => sprintf('TH-%04d-%s', 1200 + 137 * $i, chr(65 + $i % 6)),
                'name' => $vName,
                'capacity' => $cap,
                // Assurance de la ligne 4 bientôt échue, visite technique de la ligne 6 dépassée : alertes visibles.
                'insurance_expires_on' => $i === 3 ? $today->copy()->addDays(12) : $today->copy()->addMonths(4 + $i),
                'inspection_expires_on' => $i === 5 ? $today->copy()->subDays(5) : $today->copy()->addMonths(6 + $i),
            ]);
            $driver = TransportDriver::create([
                'name' => self::DRIVERS[$i],
                'phone' => sprintf('77 %03d %02d %02d', 500 + 11 * $i, mt_rand(10, 99), mt_rand(10, 99)),
                'license_expires_on' => $today->copy()->addYears(2)->addMonths($i),
            ]);
            $email = $i === 0 ? 'accompagnateur@copak.test' : sprintf('accompagnateur.%d@copak.test', $i + 1);
            $attendant = new User(['name' => self::ATTENDANTS[$i], 'email' => $email, 'password' => $password]);
            $attendant->role = Role::Accompagnateur;
            $attendant->email_verified_at = now();
            $attendant->save();

            [$name, $stops] = self::LINES[$i];
            $line = new TransportLine(['name' => $name, 'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id]);
            $line->attendant_id = $attendant->id;
            $line->save();
            $line->setRelation('vehicle', $vehicle);

            foreach ($stops as $p => [$stopName, $landmark, $before, $zone]) {
                $morning = Carbon::createFromTime(7, 45)->subMinutes($before);
                $evening = Carbon::createFromTime(17, 15)->addMinutes($before);
                TransportStop::create([
                    'transport_line_id' => $line->id, 'name' => $stopName, 'landmark' => $landmark, 'position' => $p + 1,
                    'morning_time' => $morning->format('H:i'), 'evening_time' => $evening->format('H:i'), 'zone' => $zone,
                ]);
            }
            $line->load('stops');
            $lines->push($line);
        }

        return $lines;
    }

    private function seedSubscriptions($lines, $students, SchoolYear $year, ?User $staff)
    {
        $rate = ['elementaire' => 17, 'college' => 12, 'lycee' => 8];
        $seats = $lines->mapWithKeys(fn ($l) => [$l->id => (int) floor($l->vehicle->capacity * 0.9)])->all();
        $subs = collect();

        foreach ($students as $student) {
            $isNdiaye = $student->last_name === 'Ndiaye' && in_array($student->first_name, ['Awa', 'Ibou'], true)
                && $student->guardians()->whereHas('user', fn ($q) => $q->where('email', 'parent@copak.test'))->exists();
            if (! $isNdiaye && mt_rand(1, 100) > $rate[$student->classroom->cycle->value]) {
                continue;
            }
            $line = $isNdiaye ? $lines->first() : $lines->random();
            if (! $isNdiaye && $seats[$line->id] <= 0) {
                continue; // bus plein
            }
            $seats[$line->id]--;
            $stop = $isNdiaye ? $line->stops[2] : $line->stops->random();
            $r = mt_rand(1, 100);
            $direction = $isNdiaye || $r <= 85 ? TransportDirection::AllerRetour : ($r <= 93 ? TransportDirection::Aller : TransportDirection::Retour);
            $start = $isNdiaye || mt_rand(1, 100) <= 80 ? $year->starts_on->copy() : $year->starts_on->copy()->addMonthsNoOverflow(mt_rand(1, 2))->startOfMonth();

            $sub = new TransportSubscription(['student_id' => $student->id, 'transport_stop_id' => $stop->id, 'direction' => $direction, 'starts_on' => $start->toDateString()]);
            $sub->created_by = $staff?->id;
            $sub->save();
            $sub->setRelation('stop', $stop);
            $sub->setRelation('student', $student);
            $subs->push($sub);
        }

        return $subs;
    }

    /** Forfaits depuis la rentrée. Payés comme la mensualité du même mois, sinon impayés. */
    private function seedFees($subs, SchoolYear $year, Carbon $today, ?User $staff): void
    {
        $dueDay = (int) config('jangpro.fee_due_day');
        $tuition = Fee::tuition()->whereIn('student_id', $subs->pluck('student_id'))->withSum('payments', 'amount')
            ->with(['payments' => fn ($q) => $q->latest('paid_at')])->get()->keyBy(fn ($f) => $f->student_id.'|'.$f->period);

        foreach ($subs as $sub) {
            for ($m = $sub->starts_on->copy()->startOfMonth(); $m->lte($today) && $m->lte($year->ends_on); $m->addMonth()) {
                $period = $m->format('Y-m');
                $fee = new Fee(['student_id' => $sub->student_id, 'period' => $period, 'amount' => TransportInvoicer::priceFor($sub), 'due_on' => $m->copy()->day($dueDay)->toDateString()]);
                $fee->kind = FeeKind::Transport;
                $fee->save();

                $t = $tuition->get($sub->student_id.'|'.$period);
                $tp = $t?->payments->first();
                if (! $t || ! $t->isPaid() || ! $tp) {
                    continue;
                }
                $payment = new Payment(['fee_id' => $fee->id, 'amount' => $fee->amount, 'method' => $tp->method, 'reference' => $tp->reference, 'paid_at' => $tp->paid_at]);
                $payment->recorded_by = $tp->method === PaymentMethod::Especes ? $staff?->id : null;
                $payment->save();
            }
        }
    }

    /** Trajets depuis le 1er du mois. Un élève absent en classe ce jour-là est absent au bus. */
    private function seedTrips($lines, $subs, Carbon $today): void
    {
        $absent = AttendanceRecord::where('status', AttendanceStatus::Absent)
            ->whereDate('date', '>=', $today->copy()->startOfMonth()->toDateString())
            ->get()->map(fn ($r) => $r->student_id.'|'.$r->date->toDateString())->flip();
        $byLine = $subs->groupBy(fn ($s) => $s->stop->transport_line_id);
        $now = now();
        $rows = [];

        for ($d = $today->copy()->startOfMonth(); $d->lte($today); $d->addDay()) {
            if (! TransportCalendar::isSchoolDay($d)) {
                continue;
            }
            foreach ($lines as $i => $line) {
                foreach (TripPeriod::cases() as $period) {
                    if ($d->isSameDay($today) && ($period === TripPeriod::Soir || $i === 1)) {
                        continue; // aujourd'hui : soir à faire, ligne 2 pas encore pointée
                    }
                    $trip = new TransportTrip(['transport_line_id' => $line->id, 'date' => $d->toDateString(), 'period' => $period]);
                    $trip->recorded_by = $line->attendant_id;
                    $trip->recorded_at = $d->copy()->setTime($period === TripPeriod::Matin ? 7 : 17, mt_rand(25, 50));
                    if ($d->isSameDay($today) && $i === 2) {
                        $trip->delay_minutes = 15;
                        $trip->delay_notified_at = $d->copy()->setTime(6, 58);
                    }
                    $trip->save();

                    foreach ($byLine->get($line->id, collect()) as $sub) {
                        if (! $sub->isActiveOn($d) || ! $sub->direction->covers($period)) {
                            continue;
                        }
                        $isAbsent = isset($absent[$sub->student_id.'|'.$d->toDateString()]) || mt_rand(1, 100) <= 2;
                        $rows[] = [
                            'transport_trip_id' => $trip->id, 'student_id' => $sub->student_id,
                            'status' => $isAbsent ? BoardingStatus::Absent->value : BoardingStatus::Monte->value,
                            'parent_notified_at' => $isAbsent ? $trip->recorded_at : null,
                            'created_at' => $now, 'updated_at' => $now,
                        ];
                    }
                }
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('transport_boardings')->insert($chunk);
        }
    }
}
