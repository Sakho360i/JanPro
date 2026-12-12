<?php

namespace App\Services;

use App\Contracts\MessageGateway;
use App\Enums\FeeKind;
use App\Enums\MessageChannel;
use App\Enums\PaymentIntentStatus;
use App\Enums\PaymentMethod;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\PaymentIntent;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Support\Fcfa;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre un encaissement : le montant solde les mensualités de l'élève de
 * la plus ancienne à la plus récente, et un reçu unique est émis.
 */
class PaymentRecorder
{
    public function __construct(private MessageGateway $messages) {}

    /** Mensualités non soldées de l'élève, de la plus ancienne à la plus récente. */
    public function unpaidFees(Student $student): Collection
    {
        return $student->fees()
            ->withSum('payments', 'amount')
            ->orderBy('period')
            ->orderBy('id') // à période égale (inscription et mensualité du même mois), la plus ancienne d'abord
            ->get()
            ->filter(fn (Fee $fee) => $fee->balance() > 0)
            ->values();
    }

    public function outstanding(Student $student): int
    {
        return (int) $this->unpaidFees($student)->sum(fn (Fee $fee) => $fee->balance());
    }

    public function record(
        Student $student,
        int $amount,
        PaymentMethod $method,
        ?string $reference = null,
        ?User $recorder = null,
        ?CarbonInterface $paidAt = null,
    ): Receipt {
        return DB::transaction(function () use ($student, $amount, $method, $reference, $recorder, $paidAt) {
            // Verrou sur l'élève : deux encaissements simultanés ne peuvent pas solder la même mensualité.
            Student::whereKey($student->id)->lockForUpdate()->first();
            $fees = $this->unpaidFees($student);
            $outstanding = (int) $fees->sum(fn (Fee $fee) => $fee->balance());

            if ($amount < 1) {
                throw ValidationException::withMessages(['amount' => 'Le montant doit être positif.']);
            }
            if ($amount > $outstanding) {
                throw ValidationException::withMessages([
                    'amount' => $outstanding === 0
                        ? "{$student->full_name} n'a aucune mensualité à payer."
                        : 'Le montant dépasse le reste à payer ('.Fcfa::format($outstanding).' FCFA).',
                ]);
            }

            $paidAt ??= Carbon::now();
            $receipt = new Receipt([
                'number' => 'TMP-'.Str::random(12),
                'student_id' => $student->id,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'paid_at' => $paidAt,
            ]);
            $receipt->recorded_by = $recorder?->id;
            $receipt->save();
            $receipt->number = sprintf('R%s-%06d', $paidAt->format('Y'), $receipt->id);
            $receipt->save();

            $left = $amount;
            foreach ($fees as $fee) {
                if ($left === 0) {
                    break;
                }
                $part = min($left, $fee->balance());
                $payment = new Payment([
                    'fee_id' => $fee->id,
                    'amount' => $part,
                    'method' => $method,
                    'reference' => $reference ?? $receipt->number,
                    'paid_at' => $paidAt,
                ]);
                $payment->recorded_by = $recorder?->id;
                $payment->receipt_id = $receipt->id;
                $payment->save();
                $left -= $part;
            }

            return $receipt;
        });
    }

    /** Finalise un paiement en ligne confirmé par le prestataire. Idempotent. */
    public function completeIntent(PaymentIntent $intent, string $providerReference): ?Receipt
    {
        return DB::transaction(function () use ($intent, $providerReference) {
            $intent = PaymentIntent::whereKey($intent->id)->lockForUpdate()->firstOrFail();
            if (! $intent->isPending()) {
                return $intent->receipt;
            }

            $amount = min($intent->amount, $this->outstanding($intent->student));
            $intent->provider_reference = $providerReference;
            $intent->completed_at = Carbon::now();

            if ($amount === 0) {
                // Déjà soldé entre-temps (par exemple au guichet) : rien à encaisser.
                $intent->status = PaymentIntentStatus::Annule;
                $intent->save();

                return null;
            }

            $receipt = $this->record($intent->student, $amount, $intent->method, $providerReference);
            $intent->status = PaymentIntentStatus::Reussi;
            $intent->receipt_id = $receipt->id;
            $intent->save();

            return $receipt;
        });
    }

    /** Envoie le reçu par SMS au tuteur principal (simulé). */
    public function sendReceipt(Receipt $receipt): bool
    {
        $student = $receipt->student()->with('guardians')->first();
        $guardian = $student->primaryGuardian();
        if (! $guardian) {
            return false;
        }

        $periods = $receipt->payments()->with('fee')->get()
            ->map(fn (Payment $p) => match ($p->fee->kind) {
                FeeKind::Inscription => "frais d'inscription",
                FeeKind::Cantine, FeeKind::Transport => mb_strtolower($p->fee->kind->label()).' '.Carbon::createFromFormat('!Y-m', $p->fee->period)->locale('fr')->isoFormat('MMM YYYY'),
                default => Carbon::createFromFormat('!Y-m', $p->fee->period)->locale('fr')->isoFormat('MMM YYYY'),
            })
            ->unique()->implode(', ');

        $this->messages->send(
            MessageChannel::Sms,
            $guardian->phone,
            sprintf(
                '%s : reçu %s. %s FCFA reçus pour %s (%s) par %s. Merci.',
                config('jangpro.school.name'),
                $receipt->number,
                Fcfa::format($receipt->amount),
                $student->full_name,
                $periods,
                $receipt->method->label(),
            ),
            'recu',
            $student,
        );

        $receipt->sent_at = Carbon::now();
        $receipt->save();

        return true;
    }
}
