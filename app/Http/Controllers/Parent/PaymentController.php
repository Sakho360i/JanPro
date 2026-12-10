<?php

namespace App\Http\Controllers\Parent;

use App\Contracts\PaymentProvider;
use App\Enums\PaymentIntentStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\PaymentIntent;
use App\Models\Receipt;
use App\Models\Student;
use App\Services\PaymentRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Paiement des mensualités par le parent (Wave, Orange Money). Simulé dans le prototype. */
class PaymentController extends Controller
{
    public function store(Request $request, PaymentRecorder $recorder, PaymentProvider $provider): RedirectResponse
    {
        $data = $request->validate([
            'student' => ['required', 'integer'],
            'method' => ['required', Rule::in([PaymentMethod::Wave->value, PaymentMethod::OrangeMoney->value])],
        ]);

        // Uniquement un enfant rattaché à ce compte.
        $student = Student::visibleTo($request->user())->findOrFail($data['student']);
        $method = PaymentMethod::from($data['method']);
        abort_unless($provider->supports($method), 422);

        $amount = $recorder->outstanding($student);
        if ($amount === 0) {
            return redirect()->route('parent.accueil')->with('status', "Rien à payer pour {$student->first_name}.");
        }

        $intent = new PaymentIntent(['amount' => $amount, 'method' => $method, 'provider' => $provider->name()]);
        $intent->uuid = (string) Str::uuid();
        $intent->student_id = $student->id;
        $intent->user_id = $request->user()->id;
        $intent->save();

        return redirect()->away($provider->initiate($intent));
    }

    /** Page qui imite l'écran du prestataire (simulation uniquement). */
    public function show(Request $request, PaymentIntent $intent): View
    {
        $this->authorizeIntent($request, $intent);

        return view('parent.payments.checkout', ['intent' => $intent->load('student.classroom')]);
    }

    public function confirm(Request $request, PaymentIntent $intent, PaymentRecorder $recorder): RedirectResponse
    {
        $this->authorizeIntent($request, $intent);
        abort_unless($intent->provider === 'simulation', 404);

        if (! $intent->isPending()) {
            return redirect()->route('parent.accueil');
        }

        $receipt = $recorder->completeIntent($intent, 'SIM-'.strtoupper(Str::random(10)));
        if (! $receipt) {
            return redirect()->route('parent.accueil')->with('status', 'Cette mensualité était déjà réglée : aucun montant débité.');
        }
        $recorder->sendReceipt($receipt);

        return redirect()->route('parent.receipts.show', $receipt)
            ->with('status', 'Paiement simulé réussi. Reçu '.$receipt->number.' envoyé par SMS (simulation).');
    }

    public function cancel(Request $request, PaymentIntent $intent): RedirectResponse
    {
        $this->authorizeIntent($request, $intent);
        if ($intent->isPending()) {
            $intent->status = PaymentIntentStatus::Annule;
            $intent->save();
        }

        return redirect()->route('parent.accueil')->with('status', 'Paiement annulé.');
    }

    public function receipt(Request $request, Receipt $receipt): View
    {
        abort_unless(Student::visibleTo($request->user())->whereKey($receipt->student_id)->exists(), 404);
        $receipt->load(['student.classroom', 'payments.fee']);

        return view('admin.payments.receipt', ['receipt' => $receipt, 'layout' => 'layouts.mobile']);
    }

    private function authorizeIntent(Request $request, PaymentIntent $intent): void
    {
        abort_unless($intent->user_id === $request->user()->id, 404);
    }
}
