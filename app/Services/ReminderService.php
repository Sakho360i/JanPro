<?php

namespace App\Services;

use App\Contracts\MessageGateway;
use App\Enums\FeeKind;
use App\Enums\MessageChannel;
use App\Models\Fee;
use App\Models\PaymentReminder;
use App\Models\Student;
use App\Models\User;
use App\Support\Fcfa;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Relances des familles : manuelles (une famille ou tous les retards) et
 * automatiques selon les règles de config/jangpro.php. Envoi via MessageGateway
 * (simulé : rien ne part réellement).
 */
class ReminderService
{
    public function __construct(private MessageGateway $messages) {}

    /** @return list<array{key:string,label:string,anchor:string,offset:int,channels:list<string>}> */
    public function rules(): array
    {
        return array_values(config('jangpro.reminders.rules'));
    }

    /** Relance manuelle d'une mensualité par SMS. Renvoie false si aucun tuteur joignable. */
    public function remind(Fee $fee, ?User $by = null, MessageChannel $channel = MessageChannel::Sms): bool
    {
        $student = $fee->student()->with('guardians')->first();
        $guardian = $student->primaryGuardian();
        if (! $guardian) {
            return false;
        }

        $total = (int) $student->fees()->withSum('payments', 'amount')->get()->sum(fn (Fee $f) => $f->balance());
        $this->messages->send($channel, $guardian->phone, $this->body(null, $student, $fee, $channel, $total), 'relance', $student);
        $reminder = new PaymentReminder(['fee_id' => $fee->id, 'channel' => $channel, 'automatic' => false]);
        $reminder->sent_by = $by?->id;
        $reminder->save();

        return true;
    }

    /**
     * Relance groupée : une relance par élève en retard, sur sa plus ancienne
     * mensualité échue. Les élèves déjà relancés manuellement aujourd'hui sont
     * ignorés (évite les doublons en cas de double clic).
     *
     * @param  Collection<int, Fee>  $oldestOverdueFees
     * @return array{sent:int, skipped:int}
     */
    public function remindMany(Collection $oldestOverdueFees, ?User $by, CarbonInterface $today): array
    {
        $alreadyToday = PaymentReminder::query()
            ->where('automatic', false)
            ->whereDate('payment_reminders.created_at', $today->toDateString())
            ->join('fees', 'fees.id', '=', 'payment_reminders.fee_id')
            ->pluck('fees.student_id')
            ->flip();

        $sent = 0;
        $skipped = 0;
        foreach ($oldestOverdueFees as $fee) {
            if (isset($alreadyToday[$fee->student_id]) || ! $this->remind($fee, $by)) {
                $skipped++;

                continue;
            }
            $sent++;
        }

        return compact('sent', 'skipped');
    }

    /** Date à laquelle une règle s'applique à une mensualité. */
    public function triggerDate(Fee $fee, array $rule): Carbon
    {
        $base = $rule['anchor'] === 'debut_mois'
            ? Carbon::createFromFormat('!Y-m', $fee->period)
            : $fee->due_on->copy()->startOfDay();

        return $base->addDays((int) $rule['offset']);
    }

    /** Mensualités non soldées, avec leurs relances automatiques déjà envoyées. */
    private function unpaidFees(): Collection
    {
        return Fee::query()
            ->whereRaw('amount > (select coalesce(sum(p.amount), 0) from payments p where p.fee_id = fees.id)')
            ->withSum('payments', 'amount')
            ->with(['reminders' => fn ($q) => $q->where('automatic', true)])
            ->get();
    }

    /** Rang de la règle automatique la plus avancée déjà envoyée (-1 si aucune). */
    private function sentRank(Fee $fee): int
    {
        $keys = array_column($this->rules(), 'key');

        $max = $fee->reminders->map(fn ($r) => array_search($r->rule, $keys, true))
            ->filter(fn ($i) => $i !== false)
            ->max();

        return $max === null ? -1 : (int) $max;
    }

    /**
     * Passage automatique : pour chaque mensualité non soldée, envoie la règle la
     * plus avancée déjà échue si elle (ou une plus avancée) n'a pas été envoyée.
     *
     * @return array{fees:int, messages:int, skipped:int}
     */
    public function runAutomatic(CarbonInterface $today, bool $dryRun = false): array
    {
        $rules = $this->rules();
        $stats = ['fees' => 0, 'messages' => 0, 'skipped' => 0];

        $fees = $this->unpaidFees();
        $fees->load('student.guardians');

        foreach ($fees as $fee) {
            $due = null;
            foreach ($rules as $i => $rule) {
                if ($this->triggerDate($fee, $rule)->lte($today)) {
                    $due = $i;
                }
            }
            if ($due === null || $this->sentRank($fee) >= $due) {
                continue;
            }

            $rule = $rules[$due];
            $guardian = $fee->student->primaryGuardian();
            if (! $guardian) {
                $stats['skipped']++;

                continue;
            }

            $stats['fees']++;
            foreach ($rule['channels'] as $channelValue) {
                $stats['messages']++;
                if ($dryRun) {
                    continue;
                }
                $channel = MessageChannel::from($channelValue);
                $this->messages->send($channel, $guardian->phone, $this->body($rule, $fee->student, $fee, $channel), 'relance', $fee->student);
                PaymentReminder::create(['fee_id' => $fee->id, 'channel' => $channel, 'rule' => $rule['key'], 'automatic' => true]);
            }
        }

        return $stats;
    }

    /** Prochain passage automatique qui enverra au moins un message, en l'état actuel des impayés. */
    public function nextRun(CarbonInterface $now): ?Carbon
    {
        [$h, $m] = array_map('intval', explode(':', config('jangpro.reminders.send_at')));
        $first = Carbon::instance($now)->setTime($h, $m);
        if ($first->lte($now)) {
            $first->addDay();
        }
        $first = $this->nextWorkingDay($first);

        $rules = $this->rules();
        $best = null;
        foreach ($this->unpaidFees() as $fee) {
            $sent = $this->sentRank($fee);
            foreach ($rules as $i => $rule) {
                if ($i <= $sent) {
                    continue;
                }
                $date = $this->triggerDate($fee, $rule)->setTime($h, $m);
                $date = $date->lt($first) ? $first->copy() : $this->nextWorkingDay($date);
                if ($best === null || $date->lt($best)) {
                    $best = $date;
                }
                break; // les règles suivantes de cette mensualité tombent plus tard
            }
        }

        return $best;
    }

    /** Les envois automatiques n'ont lieu que du lundi au vendredi. */
    private function nextWorkingDay(Carbon $date): Carbon
    {
        while ($date->isWeekend()) {
            $date->addDay();
        }

        return $date;
    }

    private function body(?array $rule, Student $student, Fee $fee, MessageChannel $channel = MessageChannel::Sms, int $total = 0): string
    {
        $school = config('jangpro.school.name');
        $month = Carbon::createFromFormat('!Y-m', $fee->period)->locale('fr')->isoFormat('MMMM YYYY');
        $ofMonth = (preg_match('/^[aeiou]/u', $month) ? "d'" : 'de ').$month; // d'octobre, de décembre
        $amount = Fcfa::format($fee->balance());
        // « la mensualité de décembre 2026 », « la cantine de… » ou « la facture de transport de… » (féminin partout).
        $what = match ($fee->kind) {
            FeeKind::Cantine => 'cantine',
            FeeKind::Transport => 'facture de transport',
            default => 'mensualité',
        }." {$ofMonth}";

        if ($fee->kind === FeeKind::Inscription) {
            // Frais d'inscription : même circuit de relance, autre libellé.
            if ($channel === MessageChannel::Appel) {
                return "À appeler : frais d'inscription de {$student->full_name} impayés ({$amount} FCFA).";
            }

            return "{$school} : rappel, les frais d'inscription de {$student->first_name} ({$amount} FCFA) sont à régler avant le "
                .$fee->due_on->format('d/m').'. Payez par Wave, Orange Money ou au secrétariat : '.route('parent.accueil');
        }

        if ($channel === MessageChannel::Appel) {
            return "À appeler : {$what} de {$student->full_name} impayée ({$amount} FCFA).";
        }

        if ($rule && $rule['key'] === 'lien_paiement') {
            return "{$school} : la {$what} de {$student->first_name} ({$amount} FCFA) est à régler avant le "
                .$fee->due_on->format('d/m').'. Payez par Wave ou Orange Money : '.route('parent.accueil');
        }

        $totalNote = $total > $fee->balance() ? ' (total restant dû : '.Fcfa::format($total).' FCFA)' : '';

        return "{$school} : rappel, la {$what} de {$student->first_name} ({$amount} FCFA) n'est pas encore réglée{$totalNote}. "
            .'Payez par Wave, Orange Money ou au secrétariat : '.route('parent.accueil');
    }
}
