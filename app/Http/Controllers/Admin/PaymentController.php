<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Enums\TuitionStatus;
use App\Http\Controllers\Controller;
use App\Models\Fee;
use App\Models\OutboundMessage;
use App\Models\Receipt;
use App\Models\Student;
use App\Services\PaymentRecorder;
use App\Services\ReminderService;
use App\Services\TuitionBoard;
use App\Support\XlsxWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Module « Scolarité et paiements » (direction et secrétariat). */
class PaymentController extends Controller
{
    private function filters(Request $request): array
    {
        $request->validate([
            'statut' => ['nullable', Rule::enum(TuitionStatus::class)],
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        return [$request->enum('statut', TuitionStatus::class), $request->string('q')->trim()->value() ?: null];
    }

    public function index(Request $request, PaymentRecorder $recorder, ReminderService $reminders): View
    {
        $this->authorize('collect', Fee::class);
        [$status, $search] = $this->filters($request);
        $today = Carbon::today();
        $board = new TuitionBoard($today);

        $students = $board->filtered($status, $search)->paginate(25)->withQueryString();
        $board->hydrate($students->getCollection());

        // Guichet : élève choisi depuis une ligne (?eleve=matricule) ou saisi dans le champ.
        $selected = null;
        if ($matricule = $request->string('eleve')->trim()->value()) {
            $student = Student::where('matricule', $matricule)->with('classroom')->first();
            $selected = $student ? ['student' => $student, 'outstanding' => $recorder->outstanding($student)] : null;
        }

        return view('admin.payments.index', [
            'today' => $today,
            'status' => $status,
            'search' => $search,
            'students' => $students,
            'rows' => $students->getCollection()->map(fn (Student $s) => ['student' => $s] + $board->present($s)),
            'counts' => $board->counts(),
            'debtors' => $board->rows()->where('total_balance', '>', 0)->orderBy('last_name')->orderBy('first_name')
                ->get(['matricule', 'first_name', 'last_name', 'classroom_name', 'total_balance']),
            'selected' => $selected,
            'rules' => $reminders->rules(),
            'nextRun' => $reminders->nextRun(Carbon::now()),
            'journal' => OutboundMessage::with('student')->latest('id')->limit(6)->get(),
        ]);
    }

    public function store(Request $request, PaymentRecorder $recorder): RedirectResponse
    {
        $this->authorize('collect', Fee::class);
        $data = $request->validate([
            'eleve' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:60'],
        ], [], ['eleve' => 'élève', 'amount' => 'montant', 'method' => 'moyen de paiement']);

        // Le champ accepte « Nom Prénom — Classe (MATRICULE) » (liste de suggestions) ou le matricule seul.
        $matricule = preg_match('/\(([^()]+)\)\s*$/', $data['eleve'], $m) ? $m[1] : $data['eleve'];
        $student = Student::where('matricule', trim($matricule))->first();
        if (! $student) {
            return back()->withInput()->withErrors(['eleve' => 'Élève introuvable : choisissez-le dans la liste.']);
        }

        $receipt = $recorder->record(
            $student,
            (int) $data['amount'],
            PaymentMethod::from($data['method']),
            $data['reference'] ?? null,
            $request->user(),
        );
        $sent = $recorder->sendReceipt($receipt);

        return redirect()->route('admin.receipts.show', $receipt)->with('status', $sent
            ? "Paiement enregistré. Reçu {$receipt->number} envoyé par SMS au tuteur (simulation)."
            : "Paiement enregistré. Reçu {$receipt->number} : aucun tuteur joignable, reçu non envoyé.");
    }

    public function receipt(Receipt $receipt): View
    {
        $this->authorize('collect', Fee::class);
        $receipt->load(['student.classroom', 'student.guardians', 'payments.fee', 'recorder']);

        return view('admin.payments.receipt', ['receipt' => $receipt, 'layout' => 'layouts.staff']);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $this->authorize('collect', Fee::class);
        [$status, $search] = $this->filters($request);
        $today = Carbon::today();
        $board = new TuitionBoard($today);

        $students = $board->filtered($status, $search)->get();
        $board->hydrate($students);

        $rows = $students->map(function (Student $s) use ($board) {
            $p = $board->present($s);
            $guardian = $s->primaryGuardian();

            return [
                $s->matricule,
                $s->last_name,
                $s->first_name,
                $s->classroom_name,
                $guardian?->full_name,
                $guardian?->phone,
                (int) $s->current_amount ?: null,
                (int) $s->current_paid,
                (int) $s->overdue_balance,
                (int) $s->total_balance,
                $p['status']->label(),
                $p['method'],
                $p['status']->value === 'payees' ? $p['date'] : null,
                $p['days_late'] ?: null,
            ];
        });

        $path = XlsxWriter::write('Mensualités '.$board->period(), [
            'Matricule', 'Nom', 'Prénom', 'Classe', 'Tuteur', 'Téléphone',
            'Mensualité du mois (FCFA)', 'Payé ce mois (FCFA)', 'Échu impayé (FCFA)', 'Reste dû total (FCFA)',
            'Statut', 'Moyen', 'Date de paiement', 'Jours de retard',
        ], $rows);

        $name = 'mensualites-'.$board->period().($status ? '-'.$status->value : '').'.xlsx';

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
