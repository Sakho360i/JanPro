<?php

namespace App\Models;

use App\Enums\FeeKind;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Somme due par un élève pour un mois (période AAAA-MM) : la mensualité, les
 * frais d'inscription (kind = inscription, période = mois de la validation) ou
 * le forfait cantine du mois (kind = cantine). La nature n'est pas assignable en
 * masse : elle vaut « mensualite » par défaut.
 * Statut : payée si les paiements couvrent le montant, en retard si l'échéance
 * est dépassée, sinon en attente.
 */
class Fee extends Model
{
    protected $fillable = ['student_id', 'period', 'amount', 'due_on'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'due_on' => 'date', 'kind' => FeeKind::class];
    }

    protected $attributes = ['kind' => 'mensualite'];

    public function isTuition(): bool
    {
        return $this->kind === FeeKind::Mensualite;
    }

    /** Libellé lisible : « décembre 2026 », « Frais d'inscription (déc. 2026) » ou « Cantine décembre 2026 ». */
    public function label(): string
    {
        $month = Carbon::createFromFormat('!Y-m', $this->period)->locale('fr');

        return match ($this->kind) {
            FeeKind::Mensualite => $month->isoFormat('MMMM YYYY'),
            FeeKind::Inscription => "Frais d'inscription (".$month->isoFormat('MMM YYYY').')',
            default => $this->kind->label().' '.$month->isoFormat('MMMM YYYY'),
        };
    }

    public function scopeTuition(Builder $query): Builder
    {
        return $query->where('fees.kind', FeeKind::Mensualite->value);
    }

    public function scopeOfKind(Builder $query, FeeKind $kind): Builder
    {
        return $query->where('fees.kind', $kind->value);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(PaymentReminder::class);
    }

    public function paidAmount(): int
    {
        // withSum('payments', 'amount') donne NULL quand rien n'est payé : ce n'est pas une
        // raison de refaire une requête (sinon une requête par mensualité impayée).
        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return (int) $this->payments_sum_amount;
        }

        return (int) ($this->relationLoaded('payments') ? $this->payments->sum('amount') : $this->payments()->sum('amount'));
    }

    public function balance(): int
    {
        return max(0, $this->amount - $this->paidAmount());
    }

    public function isPaid(): bool
    {
        return $this->balance() === 0;
    }

    public function daysLate(?CarbonInterface $today = null): int
    {
        $today ??= Carbon::today();

        return $this->isPaid() || $today->lte($this->due_on) ? 0 : (int) $this->due_on->diffInDays($today);
    }

    /** Mensualités non soldées dont l'échéance est passée. */
    public function scopeOverdue(Builder $query, ?CarbonInterface $today = null): Builder
    {
        $today ??= Carbon::today();

        return $query->whereDate('due_on', '<', $today->toDateString())
            ->whereRaw('amount > (select coalesce(sum(p.amount), 0) from payments p where p.fee_id = fees.id)');
    }
}
