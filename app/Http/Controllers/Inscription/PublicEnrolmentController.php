<?php

namespace App\Http\Controllers\Inscription;

use App\Enums\EnrolmentDocumentKind;
use App\Enums\EnrolmentSource;
use App\Http\Controllers\Controller;
use App\Models\EnrolmentApplication;
use App\Services\Enrolment\ApplicationIntake;
use App\Services\Enrolment\SchoolYears;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Formulaire public de pré-inscription, sans compte. Protections :
 * limite par adresse IP (route), champ piège invisible, jeton chiffré qui date
 * l'affichage du formulaire (ni trop rapide ni trop ancien), plafond de dossiers
 * par téléphone et par jour, pas de doublon, aucun SMS envoyé à la soumission
 * (le formulaire ne peut pas servir à envoyer des SMS à un inconnu), pièces
 * jointes contrôlées sur leur contenu et stockées hors du dossier public.
 */
class PublicEnrolmentController extends Controller
{
    public function create(SchoolYears $years): View
    {
        return view('inscriptions.public.create', [
            'years' => $years->open(),
            'levels' => $years->levels(),
            'documentKinds' => EnrolmentDocumentKind::cases(),
            'formToken' => Crypt::encryptString((string) Carbon::now()->getTimestamp()),
        ]);
    }

    public function store(Request $request, ApplicationIntake $intake): RedirectResponse
    {
        // Champ piège : invisible pour un humain. Un robot qui le remplit croit avoir réussi.
        if (filled($request->input('site_web'))) {
            Log::notice('Pré-inscription ignorée : champ piège rempli.');

            return redirect()->route('inscription.merci');
        }

        $this->checkFormToken((string) $request->input('jeton'));

        $data = $request->validate(
            $intake->rules(emailRequired: true) + ['consentement' => ['accepted']],
            ['consentement.accepted' => 'Merci d\'accepter le traitement des données pour envoyer la demande.'],
            $intake->attributes(),
        );
        $data = $intake->prepare($data);

        $limits = config('inscriptions.anti_abuse');
        if (EnrolmentApplication::where('source', EnrolmentSource::EnLigne->value)->where('created_at', '>=', Carbon::today())->count() >= $limits['daily_cap']) {
            throw ValidationException::withMessages(['form' => 'Le service reçoit trop de demandes aujourd\'hui. Réessayez demain ou passez au secrétariat.']);
        }
        if (EnrolmentApplication::pending()->where('guardian_phone', $data['guardian_phone'])->count() >= $limits['per_phone_pending']) {
            throw ValidationException::withMessages(['guardian_phone' => 'Plusieurs demandes sont déjà en attente pour ce numéro. Contactez le secrétariat.']);
        }

        // Demande déjà reçue : on n'en crée pas une deuxième (et on ne révèle rien de la première).
        if ($intake->duplicateOf($data)) {
            return redirect()->route('inscription.merci');
        }

        $application = $intake->create($data, EnrolmentSource::EnLigne, $request->file('documents', []), null, $request->ip());

        return redirect()->route('inscription.merci')->with('reference', $application->reference);
    }

    public function thanks(Request $request): View
    {
        return view('inscriptions.public.thanks', ['reference' => $request->session()->get('reference')]);
    }

    private function checkFormToken(string $token): void
    {
        try {
            $shownAt = (int) Crypt::decryptString($token);
        } catch (DecryptException) {
            $shownAt = 0;
        }
        $elapsed = Carbon::now()->getTimestamp() - $shownAt;
        $limits = config('inscriptions.anti_abuse');

        if ($shownAt === 0 || $elapsed > $limits['max_minutes'] * 60) {
            throw ValidationException::withMessages(['form' => 'Le formulaire a expiré. Rechargez la page puis renvoyez votre demande.']);
        }
        if ($elapsed < $limits['min_seconds']) {
            throw ValidationException::withMessages(['form' => 'Envoi trop rapide. Vérifiez le formulaire puis renvoyez-le.']);
        }
    }
}
