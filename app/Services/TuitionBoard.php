<?php

namespace App\Services;

use App\Enums\TuitionStatus;
use App\Models\SchoolYear;
use App\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Liste « Scolarité et paiements » : une ligne par élève pour le mois en cours.
 *  - en retard : au moins une mensualité échue non soldée (tous mois confondus) ;
 *  - payée : la mensualité du mois est soldée et rien n'est en retard ;
 *  - en attente : la mensualité du mois n'est pas soldée mais pas encore échue.
 * Tout est calculé en SQL pour filtrer, compter et paginer sans charger tous les élèves.
 */
class TuitionBoard
{
    public function __construct(private CarbonInterface $today) {}

    public function period(): string
    {
        return $this->today->format('Y-m');
    }

    /** Expression SQL du statut, sur les colonnes calculées par rows(). */
    private function statusSql(): string
    {
        return "case when overdue_balance > 0 then 'retard'"
            ." when current_fee_id is not null and current_paid >= current_amount then 'payees'"
            ." else 'attente' end";
    }

    /** Requête de base (sans filtre de statut), recherche appliquée. */
    public function rows(?string $search = null): Builder
    {
        $today = $this->today->toDateString();
        $period = $this->period();

        // Un seul passage sur les mensualités et les paiements, regroupé par élève (plutôt que
        // six sous-requêtes par élève) : la liste reste rapide avec plusieurs milliers d'élèves.
        $paid = DB::table('payments')->select('fee_id')->selectRaw('sum(amount) as paid')->groupBy('fee_id');
        $current = "f.kind = 'mensualite' and f.period = ?";
        $perStudent = DB::table('fees as f')
            ->leftJoinSub($paid, 'p', 'p.fee_id', '=', 'f.id')
            ->select('f.student_id')
            ->selectRaw("max(case when $current then f.id end) as current_fee_id", [$period])
            ->selectRaw("max(case when $current then f.amount end) as current_amount", [$period])
            ->selectRaw("sum(case when $current then coalesce(p.paid, 0) else 0 end) as current_paid", [$period])
            ->selectRaw('sum(case when f.due_on < ? then f.amount - coalesce(p.paid, 0) else 0 end) as overdue_balance', [$today])
            ->selectRaw('min(case when f.due_on < ? and f.amount > coalesce(p.paid, 0) then f.due_on end) as oldest_overdue', [$today])
            ->selectRaw('sum(f.amount - coalesce(p.paid, 0)) as total_balance')
            ->groupBy('f.student_id');

        $inner = Student::query()
            ->leftJoin('classrooms', 'classrooms.id', '=', 'students.classroom_id')
            ->leftJoinSub($perStudent, 'fs', 'fs.student_id', '=', 'students.id')
            ->select('students.*', 'classrooms.name as classroom_name', 'fs.current_fee_id', 'fs.current_amount', 'fs.oldest_overdue')
            ->selectRaw('coalesce(fs.current_paid, 0) as current_paid')
            ->selectRaw('coalesce(fs.overdue_balance, 0) as overdue_balance')
            ->selectRaw('coalesce(fs.total_balance, 0) as total_balance');

        if ($year = SchoolYear::current()) {
            $inner->where('classrooms.school_year_id', $year->id);
        }

        $query = Student::query()
            ->fromSub($inner, 'students')
            ->select('students.*')
            ->selectRaw($this->statusSql().' as tuition_status')
            ->where(fn (Builder $q) => $q->whereNotNull('current_fee_id')->orWhere('overdue_balance', '>', 0));

        foreach (preg_split('/\s+/', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($term, 0, 40)).'%';
            $query->where(fn (Builder $q) => $q
                ->whereLike('first_name', $like)
                ->orWhereLike('last_name', $like)
                ->orWhereLike('matricule', $like)
                ->orWhereLike('classroom_name', $like));
        }

        return $query;
    }

    public function filtered(?TuitionStatus $status, ?string $search = null): Builder
    {
        $query = $this->rows($search);
        if ($status) {
            $query->whereRaw($this->statusSql().' = ?', [$status->value]);
        }

        return $query->orderBy('last_name')->orderBy('first_name')->orderBy('id');
    }

    /** @return array{all:int, payees:int, attente:int, retard:int} */
    public function counts(?string $search = null): array
    {
        $row = DB::query()->fromSub($this->rows($search), 'r')
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(case when tuition_status = 'payees' then 1 else 0 end) as payees")
            ->selectRaw("sum(case when tuition_status = 'attente' then 1 else 0 end) as attente")
            ->selectRaw("sum(case when tuition_status = 'retard' then 1 else 0 end) as retard")
            ->first();

        return [
            'all' => (int) $row->total,
            'payees' => (int) $row->payees,
            'attente' => (int) $row->attente,
            'retard' => (int) $row->retard,
        ];
    }

    /** Charge, pour les lignes affichées, la mensualité du mois et ses paiements. */
    public function hydrate(iterable $students): void
    {
        EloquentCollection::make($students)->load([
            'guardians',
            'fees' => fn ($q) => $q->tuition()->where('period', $this->period())->with(['payments' => fn ($p) => $p->with('receipt')->latest('paid_at')->latest('id')]),
        ]);
    }

    /** Données d'affichage d'une ligne. */
    public function present(Student $s): array
    {
        $status = TuitionStatus::from($s->tuition_status);
        $fee = $s->fees->first();
        $lastPayment = $fee?->payments->first();
        $daysLate = $s->oldest_overdue ? (int) Carbon::parse($s->oldest_overdue)->startOfDay()->diffInDays($this->today->copy()->startOfDay()) : 0;

        return [
            'status' => $status,
            'amount' => match ($status) {
                TuitionStatus::Retard => (int) $s->overdue_balance,
                TuitionStatus::Attente => max(0, (int) $s->current_amount - (int) $s->current_paid),
                TuitionStatus::Payee => (int) $s->current_amount,
            },
            'method' => $status === TuitionStatus::Payee ? $lastPayment?->method?->label() : null,
            'date' => match ($status) {
                TuitionStatus::Payee => $lastPayment?->paid_at?->format('d/m/Y'),
                TuitionStatus::Attente => $fee ? 'Échéance '.$fee->due_on->format('d/m') : null,
                TuitionStatus::Retard => "Retard {$daysLate} j",
            },
            'days_late' => $daysLate,
            'fee' => $fee,
            'balance' => (int) $s->total_balance,
            'receipt' => $lastPayment?->receipt,
        ];
    }
}
