<?php

namespace Database\Seeders;

use App\Enums\AbsenceReason;
use App\Enums\AttendanceStatus;
use App\Enums\Cycle;
use App\Enums\JustificationStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\AbsenceJustification;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Fee;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * École de démonstration : COPAK, Thiès, 2026-2027.
 * Toutes les données sont FICTIVES. Interdit en production.
 */
class DemoSchoolSeeder extends Seeder
{
    private const FIRST_F = ['Awa', 'Fatou', 'Aminata', 'Khady', 'Aïda', 'Rokhaya', 'Ndèye', 'Mariama', 'Coumba', 'Astou', 'Adja', 'Bineta', 'Seynabou', 'Dieynaba', 'Sokhna', 'Maimouna', 'Yacine', 'Oumy', 'Marème', 'Ndeye Fatou'];
    private const FIRST_M = ['Moussa', 'Ibrahima', 'Cheikh', 'Ousmane', 'Mamadou', 'Serigne', 'Pape', 'Abdou', 'El Hadji', 'Modou', 'Babacar', 'Lamine', 'Aliou', 'Saliou', 'Malick', 'Omar', 'Assane', 'Daouda', 'Ibou', 'Alioune'];
    private const LAST = ['Ndiaye', 'Diop', 'Fall', 'Sarr', 'Ba', 'Mbaye', 'Sow', 'Gueye', 'Badji', 'Cissé', 'Diatta', 'Faye', 'Gaye', 'Kane', 'Diallo', 'Kâ', 'Lô', 'Thiam', 'Seck', 'Ndour', 'Sy', 'Niang', 'Mbengue', 'Touré', 'Dieng', 'Camara', 'Sène', 'Wade'];

    /** Classes et mensualité (FCFA). Montants d'après le PDF des maquettes. */
    private const CLASSES = [
        ['CI A', 'CI', Cycle::Elementaire, 25000], ['CP A', 'CP', Cycle::Elementaire, 25000], ['CP B', 'CP', Cycle::Elementaire, 25000],
        ['CE1 A', 'CE1', Cycle::Elementaire, 25000], ['CE1 B', 'CE1', Cycle::Elementaire, 25000],
        ['CE2 A', 'CE2', Cycle::Elementaire, 25000], ['CE2 B', 'CE2', Cycle::Elementaire, 25000],
        ['CM1 A', 'CM1', Cycle::Elementaire, 25000], ['CM1 B', 'CM1', Cycle::Elementaire, 25000],
        ['CM2 A', 'CM2', Cycle::Elementaire, 25000], ['CM2 B', 'CM2', Cycle::Elementaire, 25000],
        ['6e A', '6e', Cycle::College, 35000], ['6e B', '6e', Cycle::College, 35000],
        ['5e A', '5e', Cycle::College, 35000], ['5e B', '5e', Cycle::College, 35000],
        ['4e A', '4e', Cycle::College, 37500], ['4e B', '4e', Cycle::College, 37500],
        ['3e A', '3e', Cycle::College, 40000], ['3e B', '3e', Cycle::College, 40000],
        ['2nde S', '2nde', Cycle::Lycee, 40000], ['2nde L', '2nde', Cycle::Lycee, 40000],
        ['1ère S', '1ère', Cycle::Lycee, 45000], ['1ère L', '1ère', Cycle::Lycee, 45000],
        ['Tle S1', 'Tle', Cycle::Lycee, 50000], ['Tle S2', 'Tle', Cycle::Lycee, 50000], ['Tle L', 'Tle', Cycle::Lycee, 50000],
    ];

    /** Effectif par défaut de la démo. DEMO_EFFECTIF (ex. 3000) en génère davantage pour les tests de charge. */
    private const TOTAL_STUDENTS = 642;

    /** Au-delà de l'effectif par défaut : élèves visés par classe (des sections sont ajoutées). */
    private const PER_CLASS = 45;

    /** Même mot de passe pour tous les comptes parents générés : un seul calcul de hachage. */
    private ?string $parentHash = null;

    private int $parentAccounts = 0;

    private int $seq = 0;

    /** Awa Ndiaye est absente ce matin, comme sur l'écran parent du PDF. */
    private ?Student $absentToday = null;

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Les données de démonstration sont interdites en production.');
        }

        mt_srand(2026);
        $today = Carbon::today();
        $password = env('DEMO_PASSWORD') ?: 'demo-copak-2026'; // une valeur vide dans .env ne doit pas donner un mot de passe vide

        $total = max(self::TOTAL_STUDENTS, (int) env('DEMO_EFFECTIF', self::TOTAL_STUDENTS));
        $large = $total > self::TOTAL_STUDENTS;

        DB::transaction(function () use ($today, $password, $total, $large) {
            $year = SchoolYear::create([
                'label' => '2026-2027', 'starts_on' => '2026-10-01', 'ends_on' => '2027-07-31', 'is_current' => true,
            ]);

            $classes = collect($this->classList($total))->mapWithKeys(fn ($c) => [$c[0] => Classroom::create([
                'school_year_id' => $year->id, 'name' => $c[0], 'level' => $c[1], 'cycle' => $c[2], 'monthly_fee' => $c[3],
            ])]);

            // Comptes de démonstration (un par rôle).
            $director = $this->user('M. Diallo', 'directeur@copak.test', Role::Admin, $password);
            $this->user('Mme Sy (secrétariat)', 'secretariat@copak.test', Role::Secretariat, $password);
            $teacher = $this->user('M. Sène', 'enseignant@copak.test', Role::Enseignant, $password);
            $teacher->classrooms()->attach($classes['CM2 A']->id, ['subject' => 'Toutes matières']);
            $maths = $this->user('Mme Touré', 'maths@copak.test', Role::Enseignant, $password);
            $maths->classrooms()->attach([$classes['4e B']->id => ['subject' => 'Mathématiques'], $classes['3e A']->id => ['subject' => 'Mathématiques']]);
            $parentUser = $this->user('Mme Ndiaye', 'parent@copak.test', Role::Parent, $password);

            // Élèves cités dans les maquettes, avec leurs tuteurs.
            $mmeNdiaye = $this->guardian('Khadija', 'Ndiaye', '77 412 08 33', $parentUser);
            $awa = $this->student('Awa', 'Ndiaye', 'F', $classes['CM2 A'], $year->starts_on);
            $this->absentToday = $awa;
            $ibou = $this->student('Ibou', 'Ndiaye', 'M', $classes['CE1 B'], $year->starts_on);
            $mmeNdiaye->students()->attach([$awa->id => ['relationship' => 'mère', 'is_primary' => true], $ibou->id => ['relationship' => 'mère', 'is_primary' => true]]);

            $named = [
                ['Moussa', 'Sarr', 'M', '4e B', '76 220 51 19'],
                ['Fatou', 'Diop', 'F', '2nde S', '78 904 17 62'],
                ['Ibrahima', 'Fall', 'M', 'CE1 B', '77 655 30 84'],
                ['Aminata', 'Ba', 'F', 'CM1 A', null],
                ['Cheikh', 'Mbaye', 'M', '3e A', null],
                ['Khady', 'Sow', 'F', '6e B', null],
                ['Ousmane', 'Gueye', 'M', 'Tle S2', null],
            ];
            $lateNamed = ['Sarr' => 3, 'Diop' => 2, 'Fall' => 2];
            $students = collect([$awa, $ibou]);
            $forcedLate = [$awa->id => 3]; // élève => nombre de mois impayés
            foreach ($named as [$first, $last, $g, $class, $phone]) {
                $s = $this->student($first, $last, $g, $classes[$class], $year->starts_on);
                $this->guardian($this->pick($g === 'F' ? self::FIRST_M : self::FIRST_F), $last, $phone ?? $this->phone())
                    ->students()->attach($s->id, ['relationship' => 'parent', 'is_primary' => true]);
                $students->push($s);
                if (isset($lateNamed[$last])) {
                    $forcedLate[$s->id] = $lateNamed[$last];
                }
            }

            // Reste des effectifs, répartis entre les classes. Fratries : ~15 % des familles.
            $classList = $classes->values();
            $lastGuardian = null;
            if ($large) {
                // Grand effectif : chaque famille a un compte parent (parent.<n>@copak.test), pour les tests de charge.
                $this->parentHash = \Illuminate\Support\Facades\Hash::make($password);
            }
            while ($students->count() < $total) {
                $class = $classList[$students->count() % $classList->count()];
                $g = mt_rand(0, 1) ? 'F' : 'M';
                $last = $this->pick(self::LAST);
                $enrolled = mt_rand(1, 100) <= 3 ? $year->starts_on->copy()->addDays(mt_rand(5, 60)) : $year->starts_on;
                if ($lastGuardian && mt_rand(1, 100) <= 15) {
                    $s = $this->student($this->pick($g === 'F' ? self::FIRST_F : self::FIRST_M), $lastGuardian->last_name, $g, $class, $enrolled);
                    $lastGuardian->students()->attach($s->id, ['relationship' => 'parent', 'is_primary' => true]);
                } else {
                    $s = $this->student($this->pick($g === 'F' ? self::FIRST_F : self::FIRST_M), $last, $g, $class, $enrolled);
                    $lastGuardian = $this->guardian($this->pick(mt_rand(0, 1) ? self::FIRST_F : self::FIRST_M), $last, $this->phone());
                    $lastGuardian->students()->attach($s->id, ['relationship' => 'parent', 'is_primary' => true]);
                }
                $students->push($s);
            }

            $this->seedFees($students, $today, $year, $director, $forcedLate);
            // Grand effectif : tout l'historique d'appel depuis la rentrée, pas seulement 10 jours.
            $this->seedAttendance($students, $today, $teacher, $large ? $year->starts_on : null);
        });
    }

    /**
     * Mensualités d'octobre jusqu'au mois courant. Mois échus : ~95 % payés.
     * Mois courant : ~71 % payés. $forcedLate = élève => nombre de mois impayés.
     */
    private function seedFees($students, Carbon $today, SchoolYear $year, User $recorder, array $forcedLate): void
    {
        $dueDay = (int) config('jangpro.fee_due_day');
        $periods = [];
        for ($m = $year->starts_on->copy()->startOfMonth(); $m->lte($today) && $m->lte($year->ends_on); $m->addMonth()) {
            $periods[] = $m->copy();
        }

        foreach ($students as $student) {
            $unpaidTail = $forcedLate[$student->id] ?? null;
            foreach ($periods as $i => $month) {
                $isCurrent = $month->isSameMonth($today);
                $fee = Fee::create([
                    'student_id' => $student->id,
                    'period' => $month->format('Y-m'),
                    'amount' => $student->classroom->monthly_fee,
                    'due_on' => $month->copy()->day($dueDay),
                ]);

                $remaining = count($periods) - $i; // 1 = mois courant
                $paid = $unpaidTail !== null
                    ? $remaining > $unpaidTail
                    : mt_rand(1, 1000) <= ($isCurrent ? 710 : ($remaining === 2 ? 950 : 1000));

                if (! $paid) {
                    continue;
                }

                $latest = $isCurrent ? $today->copy() : $month->copy()->endOfMonth();
                $paidAt = $month->copy()->addDays(mt_rand(0, max(0, min(14, $latest->day - 1))))->setTime(mt_rand(8, 17), mt_rand(0, 59));
                $r = mt_rand(1, 100);
                $method = $r <= 62 ? PaymentMethod::Wave : ($r <= 83 ? PaymentMethod::OrangeMoney : PaymentMethod::Especes);

                $payment = new Payment([
                    'fee_id' => $fee->id,
                    'amount' => $fee->amount,
                    'method' => $method,
                    'reference' => $method === PaymentMethod::Especes ? null : 'DEMO-'.strtoupper(bin2hex(random_bytes(4))),
                    'paid_at' => $paidAt,
                ]);
                $payment->recorded_by = $method === PaymentMethod::Especes ? $recorder->id : null;
                $payment->save();
            }
        }
    }

    /**
     * Appels des 10 derniers jours ouvrés (un appel par classe et par jour) : ~94 % de présents
     * dont quelques retards. Les parents des absents et retards du jour ont été « prévenus »
     * (SMS simulé), et quelques justificatifs attendent l'examen de la direction.
     */
    private function seedAttendance($students, Carbon $today, User $teacher, ?Carbon $since = null): void
    {
        $days = [];
        for ($d = $today->copy(); $since ? $d->gte($since) : count($days) < 10; $d->subDay()) {
            if (! $d->isWeekend()) {
                $days[] = $d->copy();
            }
        }

        $byClass = $students->groupBy('classroom_id');
        foreach ($days as $day) {
            foreach ($byClass as $classroomId => $classStudents) {
                $session = new AttendanceSession;
                $session->classroom_id = $classroomId;
                $session->date = $day->toDateString();
                $session->taken_by = $teacher->id;
                $session->taken_at = $day->copy()->setTime(8, mt_rand(0, 25));
                $session->save();

                foreach ($classStudents as $student) {
                    $r = mt_rand(1, 1000);
                    $status = match (true) {
                        $day->isSameDay($today) && $student->is($this->absentToday) => AttendanceStatus::Absent,
                        $r <= 58 => AttendanceStatus::Absent,
                        $r <= 76 => AttendanceStatus::Retard,
                        default => AttendanceStatus::Present,
                    };
                    $record = new AttendanceRecord(['student_id' => $student->id, 'date' => $day, 'status' => $status]);
                    $record->recorded_by = $teacher->id;
                    $record->attendance_session_id = $session->id;
                    if ($status->needsNotice()) {
                        $record->parent_notified_at = $session->taken_at->copy()->addMinutes(1);
                        $session->notified_count++;
                    }
                    $record->save();

                    // Passé : environ un tiers des absences justifiées, quelques justificatifs en attente.
                    if ($status->needsNotice() && ! $day->isSameDay($today)) {
                        $j = mt_rand(1, 100);
                        if ($j <= 38) {
                            $justification = new AbsenceJustification(['reason' => $this->pick([AbsenceReason::Maladie->value, AbsenceReason::Maladie->value, AbsenceReason::Transport->value, AbsenceReason::Famille->value, AbsenceReason::RendezVousMedical->value])]);
                            $justification->attendance_record_id = $record->id;
                            $justification->status = $j <= 35 ? JustificationStatus::Acceptee : JustificationStatus::EnAttente;
                            $justification->save();
                        }
                    }
                }
                $session->save();
            }
        }
    }

    /**
     * Classes de la démo. Pour un grand effectif, des sections sont ajoutées à chaque niveau
     * (CI B, 6e C, Tle S3...) pour garder environ PER_CLASS élèves par classe.
     */
    private function classList(int $total): array
    {
        $list = self::CLASSES;
        $extra = (int) ceil($total / self::PER_CLASS) - count($list);
        $levels = array_values(array_unique(array_column($list, 1)));
        $used = array_column($list, 0);
        for ($i = 0; $i < $extra; $i++) {
            $level = $levels[$i % count($levels)];
            $model = collect($list)->firstWhere(1, $level);
            // Lycée : séries scientifiques numérotées (S3, S4...) ; ailleurs, lettres suivantes (sans L).
            for ($n = 1; ; $n++) {
                $name = in_array($level, ['2nde', '1ère', 'Tle'], true) ? "$level S".($n + 2) : $level.' '.chr(ord('A') + $n);
                if (! in_array($name, $used, true) && ! str_ends_with($name, ' L')) {
                    break;
                }
            }
            $used[] = $name;
            $list[] = [$name, $level, $model[2], $model[3]];
        }

        return $list;
    }

    private function user(string $name, string $email, Role $role, string $password): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->role = $role;
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    private function guardian(string $first, string $last, string $phone, ?User $account = null): Guardian
    {
        if (! $account && $this->parentHash) {
            $account = new User(['name' => $first.' '.$last, 'email' => sprintf('parent.%04d@copak.test', ++$this->parentAccounts), 'password' => $this->parentHash]);
            $account->role = Role::Parent;
            $account->email_verified_at = now();
            $account->save();
        }
        $g = new Guardian(['first_name' => $first, 'last_name' => $last, 'phone' => $phone]);
        $g->user_id = $account?->id;
        $g->save();

        return $g;
    }

    private function student(string $first, string $last, string $gender, Classroom $class, Carbon $enrolled): Student
    {
        return Student::create([
            'matricule' => sprintf('COP-26-%04d', ++$this->seq),
            'first_name' => $first,
            'last_name' => $last,
            'gender' => $gender,
            'classroom_id' => $class->id,
            'birth_date' => Carbon::create(2026 - $this->ageFor($class->level), mt_rand(1, 12), mt_rand(1, 28)),
            'enrolled_on' => $enrolled,
        ]);
    }

    private function ageFor(string $level): int
    {
        return ['CI' => 6, 'CP' => 7, 'CE1' => 8, 'CE2' => 9, 'CM1' => 10, 'CM2' => 11, '6e' => 12, '5e' => 13, '4e' => 14, '3e' => 15, '2nde' => 16, '1ère' => 17, 'Tle' => 18][$level] ?? 10;
    }

    private function pick(array $list): string
    {
        return $list[mt_rand(0, count($list) - 1)];
    }

    /** Numéro fictif au format sénégalais (aucun SMS n'est envoyé). */
    private function phone(): string
    {
        return sprintf('%s %03d %02d %02d', $this->pick(['77', '78', '76', '70']), mt_rand(0, 999), mt_rand(0, 99), mt_rand(0, 99));
    }
}
