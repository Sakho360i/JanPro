<?php

namespace App\Services\Enrolment;

use App\Contracts\MessageGateway;
use App\Enums\EnrolmentStatus;
use App\Enums\EnrolmentType;
use App\Enums\FeeKind;
use App\Enums\MessageChannel;
use App\Enums\Role;
use App\Models\Classroom;
use App\Models\EnrolmentApplication;
use App\Models\Fee;
use App\Models\Guardian;
use App\Models\RegistrationFee;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Support\Fcfa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Décision sur un dossier. La validation crée (ou reprend) l'élève, le tuteur et
 * le compte parent, affecte la classe et émet les frais d'inscription, qui se
 * paient ensuite comme une mensualité (guichet, Wave, Orange Money).
 */
class EnrolmentDecision
{
    public function __construct(private MessageGateway $messages) {}

    /**
     * @param  int|null  $guardianId  tuteur existant à rattacher, null pour en créer un
     * @param  int|null  $feeAmount  frais d'inscription décidés pour ce dossier (null = grille de l'année)
     * @return array{application: EnrolmentApplication, invitation: ?string, sms: bool}
     */
    public function approve(EnrolmentApplication $application, Classroom $classroom, ?int $guardianId, ?string $email, User $by, ?int $feeAmount = null): array
    {
        $result = DB::transaction(function () use ($application, $classroom, $guardianId, $email, $by, $feeAmount) {
            $application = EnrolmentApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            if (! $application->isPending()) {
                throw ValidationException::withMessages(['application' => 'Ce dossier a déjà été traité.']);
            }
            if ($classroom->school_year_id !== $application->school_year_id) {
                throw ValidationException::withMessages(['classroom_id' => "Choisissez une classe de l'année {$application->schoolYear->label}."]);
            }

            $year = $application->schoolYear;
            $today = Carbon::today();
            $isCurrentYear = $year->is_current;
            $email = $email ? Str::lower(trim($email)) : null;

            // Élève.
            if ($application->type === EnrolmentType::Reinscription) {
                $student = Student::findOrFail($application->student_id);
            } else {
                $student = new Student([
                    'first_name' => $application->first_name,
                    'last_name' => $application->last_name,
                    'birth_date' => $application->birth_date,
                    'gender' => $application->gender,
                ]);
                $student->matricule = $this->nextMatricule($year);
                $student->save();
            }
            // L'année en cours : la classe s'applique tout de suite. Année suivante : à la rentrée.
            if ($isCurrentYear) {
                $student->classroom_id = $classroom->id;
                $student->enrolled_on ??= $today;
                $student->save();
                $application->applied_at = Carbon::now();
            }

            // Tuteur : existant (même téléphone ou e-mail, choisi par le secrétariat) ou nouveau.
            $guardian = $guardianId ? Guardian::findOrFail($guardianId) : null;
            if (! $guardian) {
                $guardian = Guardian::create([
                    'first_name' => $application->guardian_first_name,
                    'last_name' => $application->guardian_last_name,
                    'phone' => $application->guardian_phone,
                ]);
            }
            if (! $guardian->students()->whereKey($student->id)->exists()) {
                $hasPrimary = $student->guardians()->wherePivot('is_primary', true)->exists();
                $guardian->students()->attach($student->id, ['relationship' => $application->relationship, 'is_primary' => ! $hasPrimary]);
            }

            // Compte parent, si le tuteur n'en a pas encore.
            $invitationFor = null;
            if (! $guardian->user_id && $email) {
                if (User::where('email', $email)->exists()) {
                    throw ValidationException::withMessages(['guardian_email' => 'Cet e-mail a déjà un compte : rattachez le dossier au tuteur existant ou corrigez l\'e-mail.']);
                }
                $user = new User([
                    'name' => "{$guardian->first_name} {$guardian->last_name}",
                    'email' => $email,
                    'password' => Str::random(48), // inutilisable : le parent choisit le sien via le lien
                    'phone' => $guardian->phone,
                ]);
                $user->role = Role::Parent;
                $user->save();
                $guardian->user_id = $user->id;
                $guardian->save();
                $invitationFor = $user;
            }

            // Frais d'inscription, encaissés par le module paiements.
            $fee = $this->registrationFee($feeAmount ?? RegistrationFee::amountFor($year->id, $classroom->level, $application->type), $student, $today);

            $application->student_id = $student->id;
            $application->guardian_id = $guardian->id;
            $application->classroom_id = $classroom->id;
            $application->fee_id = $fee?->id;
            $application->status = EnrolmentStatus::Validee;
            $application->reviewed_by = $by->id;
            $application->reviewed_at = Carbon::now();
            $application->save();

            return compact('application', 'student', 'guardian', 'fee', 'invitationFor', 'classroom', 'year');
        });

        $invitation = $result['invitationFor']
            ? route('invitation.show', ['token' => Password::broker('invitations')->createToken($result['invitationFor']), 'email' => $result['invitationFor']->email])
            : null;

        $this->messages->send(
            MessageChannel::Sms,
            $result['guardian']->phone,
            $this->approvalText($result['student'], $result['classroom'], $result['year'], $result['fee'], $invitation, (bool) $result['guardian']->user_id),
            'inscription',
            $result['student'],
        );

        return ['application' => $result['application'], 'invitation' => $invitation, 'sms' => true];
    }

    public function refuse(EnrolmentApplication $application, string $note, bool $notify, User $by): EnrolmentApplication
    {
        $application = DB::transaction(function () use ($application, $note, $by) {
            $application = EnrolmentApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            if (! $application->isPending()) {
                throw ValidationException::withMessages(['application' => 'Ce dossier a déjà été traité.']);
            }
            $application->status = EnrolmentStatus::Refusee;
            $application->decision_note = $note;
            $application->reviewed_by = $by->id;
            $application->reviewed_at = Carbon::now();
            $application->save();

            return $application;
        });

        if ($notify) {
            $this->messages->send(
                MessageChannel::Sms,
                $application->guardian_phone,
                sprintf(
                    '%s : nous ne pouvons pas donner suite à la demande d\'inscription de %s pour %s (dossier %s). Le secrétariat reste à votre disposition.',
                    config('jangpro.school.name'), $application->first_name, $application->schoolYear->label, $application->reference,
                ),
                'inscription',
                $application->student,
            );
        }

        return $application;
    }

    /**
     * Rentrée : l'année préparée devient l'année en cours et chaque élève validé
     * pour cette année rejoint sa classe. Idempotent.
     *
     * @return array{moved:int}
     */
    public function startYear(SchoolYear $year): array
    {
        return DB::transaction(function () use ($year) {
            SchoolYear::where('id', '!=', $year->id)->update(['is_current' => false]);
            $year->is_current = true;
            $year->save();

            $moved = 0;
            EnrolmentApplication::query()
                ->where('school_year_id', $year->id)
                ->where('status', EnrolmentStatus::Validee->value)
                ->whereNull('applied_at')
                ->whereNotNull('classroom_id')
                ->with('student')
                ->each(function (EnrolmentApplication $application) use ($year, &$moved) {
                    if ($student = $application->student) {
                        $student->classroom_id = $application->classroom_id;
                        $student->enrolled_on ??= $year->starts_on;
                        $student->save();
                        $moved++;
                    }
                    $application->applied_at = Carbon::now();
                    $application->save();
                });

            return ['moved' => $moved];
        });
    }

    private function registrationFee(int $amount, Student $student, Carbon $today): ?Fee
    {
        if ($amount <= 0) {
            return null;
        }

        $fee = new Fee([
            'student_id' => $student->id,
            'period' => $today->format('Y-m'),
            'amount' => $amount,
            'due_on' => $today->copy()->addDays((int) config('inscriptions.fee_due_days')),
        ]);
        $fee->kind = FeeKind::Inscription;

        $existing = Fee::where('student_id', $student->id)->where('kind', FeeKind::Inscription->value)->where('period', $fee->period)->first();
        if ($existing) {
            return $existing;
        }
        $fee->save();

        return $fee;
    }

    /** Matricule de la forme COP-27-0001 (année de rentrée sur 2 chiffres, rang dans l'année). */
    private function nextMatricule(SchoolYear $year): string
    {
        $prefix = sprintf('%s-%s-', config('inscriptions.matricule_prefix'), $year->starts_on->format('y'));
        $last = Student::where('matricule', 'like', $prefix.'%')->orderByDesc('matricule')->value('matricule');
        $n = $last ? (int) substr($last, strlen($prefix)) : 0;

        do {
            $matricule = $prefix.sprintf('%04d', ++$n);
        } while (Student::where('matricule', $matricule)->exists());

        return $matricule;
    }

    private function approvalText(Student $student, Classroom $classroom, SchoolYear $year, ?Fee $fee, ?string $invitation, bool $hasAccount): string
    {
        $text = sprintf('%s : inscription de %s validée en %s pour %s.', config('jangpro.school.name'), $student->first_name, $classroom->name, $year->label);
        if ($fee) {
            $text .= sprintf(' Frais d\'inscription : %s FCFA avant le %s (Wave, Orange Money ou secrétariat).', Fcfa::format($fee->amount), $fee->due_on->format('d/m'));
        }
        if ($invitation) {
            $text .= ' Activez votre espace parent : '.$invitation;
        } elseif ($hasAccount) {
            $text .= ' Retrouvez-le dans votre espace parent : '.route('login');
        }

        return $text;
    }
}
