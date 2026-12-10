<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EnrolmentDocumentKind;
use App\Enums\EnrolmentSource;
use App\Enums\EnrolmentStatus;
use App\Enums\EnrolmentType;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\EnrolmentApplication;
use App\Models\EnrolmentDocument;
use App\Models\RegistrationFee;
use App\Models\Student;
use App\Services\Enrolment\ApplicationIntake;
use App\Services\Enrolment\EnrolmentDecision;
use App\Services\Enrolment\SchoolYears;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** File des dossiers d'inscription (direction et secrétariat). */
class EnrolmentController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', EnrolmentApplication::class);
        $request->validate([
            'statut' => ['nullable', Rule::enum(EnrolmentStatus::class)],
            'q' => ['nullable', 'string', 'max:80'],
        ]);
        $status = $request->has('statut') ? $request->enum('statut', EnrolmentStatus::class) : EnrolmentStatus::EnAttente;
        $search = $request->string('q')->trim()->value() ?: null;

        $query = EnrolmentApplication::query()->with(['schoolYear', 'classroom'])->withCount('documents');
        if ($status) {
            $query->where('status', $status->value);
        }
        foreach (preg_split('/\s+/', (string) $search, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($term, 0, 40)).'%';
            $query->where(fn ($q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                ->orWhere('reference', 'like', $like)->orWhere('guardian_phone', 'like', $like)
                ->orWhere('guardian_last_name', 'like', $like));
        }

        $counts = EnrolmentApplication::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.inscriptions.index', [
            'applications' => $query->orderBy('created_at', $status === EnrolmentStatus::EnAttente ? 'asc' : 'desc')->orderBy('id')->paginate(25)->withQueryString(),
            'status' => $status,
            'search' => $search,
            'counts' => $counts,
        ]);
    }

    public function create(SchoolYears $years): View
    {
        $this->authorize('create', EnrolmentApplication::class);

        return view('admin.inscriptions.create', [
            'years' => $years->open(),
            'levels' => $years->levels(),
            'documentKinds' => EnrolmentDocumentKind::cases(),
        ]);
    }

    public function store(Request $request, ApplicationIntake $intake): RedirectResponse
    {
        $this->authorize('create', EnrolmentApplication::class);
        $data = $intake->prepare($request->validate($intake->rules(emailRequired: false), [], $intake->attributes()));

        if ($duplicate = $intake->duplicateOf($data)) {
            return redirect()->route('admin.inscriptions.show', $duplicate)->with('status', "Un dossier identique est déjà en attente ({$duplicate->reference}).");
        }

        $application = $intake->create($data, EnrolmentSource::Secretariat, $request->file('documents', []), $request->user());

        return redirect()->route('admin.inscriptions.show', $application)->with('status', "Dossier {$application->reference} créé. Vous pouvez le valider ci-dessous.");
    }

    public function show(EnrolmentApplication $application, ApplicationIntake $intake): View
    {
        $this->authorize('view', $application);
        $application->load(['schoolYear', 'documents', 'student.classroom', 'guardian.user', 'guardian.students.classroom', 'classroom', 'fee.payments', 'reviewer']);

        $classrooms = Classroom::where('school_year_id', $application->school_year_id)
            ->withCount('students')
            ->get()
            ->sortBy(fn (Classroom $c) => [array_search($c->level, config('inscriptions.levels'), true), $c->name])
            ->values();
        // Classe proposée : celle du niveau souhaité la moins chargée.
        $suggested = $classrooms->where('level', $application->desired_level)->sortBy('students_count')->first();
        // Pour l'année suivante, l'effectif compte les élèves déjà affectés par dossier validé.
        $planned = EnrolmentApplication::where('school_year_id', $application->school_year_id)
            ->where('status', EnrolmentStatus::Validee->value)->whereNull('applied_at')
            ->selectRaw('classroom_id, count(*) as n')->groupBy('classroom_id')->pluck('n', 'classroom_id');

        $similarStudents = $application->type === EnrolmentType::Nouvelle
            ? Student::with('classroom')
                ->whereRaw('lower(last_name) = ?', [Str::lower($application->last_name)])
                ->whereRaw('lower(first_name) = ?', [Str::lower($application->first_name)])
                ->limit(5)->get()
            : collect();

        return view('admin.inscriptions.show', [
            'application' => $application,
            'classrooms' => $classrooms,
            'planned' => $planned,
            'suggested' => $suggested,
            'guardians' => $application->isPending() ? $intake->matchingGuardians($application) : collect(),
            'similarStudents' => $similarStudents,
            'feeAmount' => RegistrationFee::amountFor($application->school_year_id, $application->desired_level, $application->type),
        ]);
    }

    public function approve(Request $request, EnrolmentApplication $application, EnrolmentDecision $decision): RedirectResponse
    {
        $this->authorize('decide', $application);
        $data = $request->validate([
            'classroom_id' => ['required', 'integer', Rule::exists('classrooms', 'id')->where('school_year_id', $application->school_year_id)],
            'guardian' => ['required', 'string', 'max:20'],
            'guardian_email' => ['nullable', 'email', 'max:255'],
            'fee_amount' => ['required', 'integer', 'min:0', 'max:5000000'],
        ], [], ['classroom_id' => 'classe', 'guardian' => 'tuteur', 'guardian_email' => 'e-mail', 'fee_amount' => 'frais d\'inscription']);

        // « nouveau » ou l'identifiant d'un tuteur proposé (même téléphone ou e-mail, ou déjà lié à l'élève).
        $guardianId = null;
        if ($data['guardian'] !== 'nouveau') {
            $allowed = app(ApplicationIntake::class)->matchingGuardians($application)->pluck('id')
                ->push($application->guardian_id)->filter()->map(fn ($id) => (string) $id);
            abort_unless($allowed->contains($data['guardian']), 422, 'Tuteur non proposé pour ce dossier.');
            $guardianId = (int) $data['guardian'];
        }

        $result = $decision->approve($application, Classroom::findOrFail($data['classroom_id']), $guardianId, $data['guardian_email'] ?? null, $request->user(), (int) $data['fee_amount']);
        $app = $result['application'];

        $message = "Dossier {$app->reference} validé : {$app->full_name} en {$app->classroom->name} ({$app->schoolYear->label}).";
        $message .= $app->fee ? ' Frais d\'inscription ajoutés au guichet.' : '';
        $message .= $result['invitation'] ? ' Compte parent créé, lien d\'activation envoyé par SMS (simulation).' : ' SMS envoyé au tuteur (simulation).';

        return redirect()->route('admin.inscriptions.show', $app)->with('status', $message);
    }

    public function refuse(Request $request, EnrolmentApplication $application, EnrolmentDecision $decision): RedirectResponse
    {
        $this->authorize('decide', $application);
        $data = $request->validate([
            'decision_note' => ['required', 'string', 'max:500'],
            'notify' => ['nullable', 'boolean'],
        ], [], ['decision_note' => 'motif']);

        $decision->refuse($application, $data['decision_note'], $request->boolean('notify'), $request->user());

        return redirect()->route('admin.inscriptions.index')->with('status', "Dossier {$application->reference} refusé.");
    }

    /** Téléchargement d'une pièce : toujours en pièce jointe, jamais affichée dans la page. */
    public function document(EnrolmentApplication $application, EnrolmentDocument $document): StreamedResponse
    {
        $this->authorize('view', $application);
        abort_unless($document->enrolment_application_id === $application->id, 404);

        $extension = pathinfo($document->path, PATHINFO_EXTENSION);
        $name = Str::slug($application->reference.' '.$document->kind->value).'.'.$extension;

        return Storage::disk(config('inscriptions.uploads.disk'))->download($document->path, $name, [
            'Content-Type' => $document->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
