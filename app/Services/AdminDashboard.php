<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\PaymentMethod;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\EnrolmentApplication;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\SchoolYear;
use App\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Calcule les indicateurs du tableau de bord de la direction. */
class AdminDashboard
{
    public function __construct(private CarbonInterface $today) {}

    public function period(): string
    {
        return $this->today->format('Y-m');
    }

    /** @return array{total:int, since_start:int} */
    public function enrolment(): array
    {
        $year = SchoolYear::current();
        $students = Student::query()->whereHas('classroom', fn ($q) => $q->where('school_year_id', $year?->id));

        return [
            'total' => (clone $students)->count(),
            'since_start' => $year ? (clone $students)->whereDate('enrolled_on', '>', $year->starts_on)->count() : 0,
        ];
    }

    /** @return array{rate:?int, absent:int, late:int, recorded:int} */
    public function attendanceToday(): array
    {
        $counts = AttendanceRecord::query()
            ->whereDate('date', $this->today->toDateString())
            ->select('status', DB::raw('count(*) as n'))
            ->groupBy('status')
            ->pluck('n', 'status');

        $present = (int) ($counts[AttendanceStatus::Present->value] ?? 0);
        $absent = (int) ($counts[AttendanceStatus::Absent->value] ?? 0);
        $late = (int) ($counts[AttendanceStatus::Retard->value] ?? 0);
        $recorded = $present + $absent + $late;

        return [
            // Un élève en retard est présent.
            'rate' => $recorded > 0 ? (int) round(100 * ($present + $late) / $recorded) : null,
            'absent' => $absent,
            'late' => $late,
            'recorded' => $recorded,
        ];
    }

    /** @return array{collected:int, expected:int, rate:int} */
    public function collection(): array
    {
        $expected = (int) Fee::tuition()->where('period', $this->period())->sum('amount');
        $collected = (int) Payment::whereHas('fee', fn ($q) => $q->tuition()->where('period', $this->period()))->sum('amount');

        return [
            'collected' => $collected,
            'expected' => $expected,
            'rate' => $expected > 0 ? (int) floor(100 * $collected / $expected) : 0,
        ];
    }

    /** Mensualités échues non soldées, toutes périodes confondues. */
    public function overdueFees(): Collection
    {
        return Fee::query()
            ->overdue($this->today)
            ->withSum('payments', 'amount')
            ->with(['student.classroom', 'student.guardians' => fn ($q) => $q->orderByDesc('guardian_student.is_primary')])
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();
    }

    /**
     * Regroupe les mensualités échues par élève : montant total dû et plus
     * ancien retard. Trié du plus ancien retard au plus récent.
     *
     * @return Collection<int, array{student: Student, balance:int, days_late:int, fee: Fee}>
     */
    public function lateStudents(Collection $overdue): Collection
    {
        return $overdue
            ->groupBy('student_id')
            ->map(fn (Collection $fees) => [
                'student' => $fees->first()->student,
                'balance' => (int) $fees->sum(fn (Fee $f) => $f->balance()),
                'days_late' => (int) $fees->max(fn (Fee $f) => $f->daysLate($this->today)),
                'fee' => $fees->first(), // la plus ancienne, cible de la relance
            ])
            ->sortByDesc('days_late')
            ->values();
    }

    /** @return array{families:int, amount:int} */
    public function lateFamilies(Collection $lateStudents): array
    {
        // Une famille = le tuteur principal ; à défaut, l'élève lui-même.
        $families = $lateStudents
            ->map(function (array $row) {
                $guardian = $row['student']->guardians->first();

                return $guardian ? 'g'.$guardian->id : 's'.$row['student']->id;
            })
            ->unique()
            ->count();

        return ['families' => $families, 'amount' => (int) $lateStudents->sum('balance')];
    }

    /** Répartition des encaissements du mois par moyen de paiement (en % du montant). */
    public function paymentMethods(): array
    {
        $start = $this->today->copy()->startOfMonth();
        $end = $this->today->copy()->endOfMonth();

        $sums = Payment::query()
            ->whereBetween('paid_at', [$start, $end])
            ->select('method', DB::raw('sum(amount) as total'))
            ->groupBy('method')
            ->pluck('total', 'method');

        $all = (int) $sums->sum();

        return collect(PaymentMethod::cases())->map(fn (PaymentMethod $m) => [
            'method' => $m,
            'percent' => $all > 0 ? (int) round(100 * ($sums[$m->value] ?? 0) / $all) : 0,
        ])->all();
    }

    /**
     * Mensualités des derniers mois : nombre d'élèves à jour et en retard par mois
     * (mois en cours compris ; une mensualité pas encore échue n'est pas comptée).
     *
     * @return list<array{period:string, label:string, paid:int, late:int}>
     */
    public function monthlyFeeStatus(int $months = 5): array
    {
        // Pas de mois avant la rentrée de l'année scolaire en cours.
        $start = SchoolYear::current()?->starts_on?->copy()->startOfMonth();
        $rows = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $month = $this->today->copy()->startOfMonth()->subMonthsNoOverflow($i);
            if ($start && $month->lt($start)) {
                continue;
            }
            // Compté en SQL : charger chaque mensualité coûte cher avec des milliers d'élèves.
            $paidOf = '(select coalesce(sum(p.amount), 0) from payments p where p.fee_id = fees.id)';
            $counts = Fee::tuition()->where('period', $month->format('Y-m'))->toBase()
                ->selectRaw("sum(case when amount <= $paidOf then 1 else 0 end) as paid")
                ->selectRaw("sum(case when amount > $paidOf and due_on < ? then 1 else 0 end) as late", [$this->today->toDateString()])
                ->first();
            $rows[] = [
                'period' => $month->format('Y-m'),
                'label' => ucfirst($month->locale('fr')->isoFormat('MMM')),
                'paid' => (int) $counts->paid,
                'late' => (int) $counts->late,
            ];
        }

        return $rows;
    }

    /**
     * Derniers événements de l'école (paiements, demandes d'inscription, annonces),
     * du plus récent au plus ancien.
     *
     * @return Collection<int, array{at: CarbonInterface, kind:string, text:string}>
     */
    public function recentActivity(int $limit = 4): Collection
    {
        // Pas d'événement « dans le futur » (paiements de démonstration datés plus tard dans la journée).
        $now = $this->today->isToday() ? \Illuminate\Support\Carbon::now() : $this->today->copy()->endOfDay();
        $perKind = max(1, intdiv($limit, 2));

        $payments = Payment::query()->with('fee.student')->where('paid_at', '<=', $now)
            ->latest('paid_at')->take($perKind)->get()
            ->map(fn (Payment $p) => [
                'at' => $p->paid_at,
                'kind' => 'paiement',
                'text' => 'Paiement reçu pour '.($p->fee?->student?->full_name ?? 'un élève').' ('.\App\Support\Fcfa::format($p->amount).' FCFA)',
            ]);

        $applications = EnrolmentApplication::query()->where('created_at', '<=', $now)->latest()->take($perKind)->get()
            ->map(fn (EnrolmentApplication $a) => [
                'at' => $a->created_at,
                'kind' => 'inscription',
                'text' => "Demande d'inscription : ".$a->full_name.' ('.$a->desired_level.')',
            ]);

        $announcements = Announcement::query()->whereNotNull('sent_at')->where('sent_at', '<=', $now)->latest('sent_at')->take($perKind)->get()
            ->map(fn (Announcement $a) => [
                'at' => $a->sent_at,
                'kind' => 'annonce',
                'text' => 'Annonce : '.$a->title,
            ]);

        return $payments->concat($applications)->concat($announcements)
            ->filter(fn (array $e) => $e['at'] !== null && $e['at']->lte($now))
            ->sortByDesc(fn (array $e) => $e['at']->timestamp)
            ->take($limit)
            ->values();
    }
}
