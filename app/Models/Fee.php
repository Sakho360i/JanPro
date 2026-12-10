<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Mensualité due par un élève pour un mois (période AAAA-MM).
 * Statut : payée si les paiements couvrent le montant, en retard si l'échéance
 * est dépassée, sinon en attente.
 */
class Fee extends Model
{
    protected $fillable = ['student_id', 'period', 'amount', 'due_on'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'due_on' => 'date'];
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
        return (int) ($this->payments_sum_amount ?? $this->payments()->sum('amount'));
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
