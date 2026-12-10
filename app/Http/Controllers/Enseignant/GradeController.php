<?php

namespace App\Http\Controllers\Enseignant;

use App\Enums\EvaluationKind;
use App\Http\Controllers\Controller;
use App\Models\ClassroomSubject;
use App\Models\Evaluation;
use App\Models\Grade;
use App\Models\Student;
use App\Models\Term;
use App\Policies\EvaluationPolicy;
use App\Support\Note;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Saisie des notes par l'enseignant (maquette page 4, mobile). */
class GradeController extends Controller
{
    public function index(Request $request): View
    {
        $term = Term::current();
        $assignments = ClassroomSubject::with(['classroom', 'subject'])
            ->where('teacher_id', $request->user()->id)
            ->get()
            ->sortBy(fn ($a) => [$a->classroom->name, $a->subject->name])
            ->values();

        $evaluations = $term ? Evaluation::query()
            ->where('term_id', $term->id)
            ->where(function ($q) use ($assignments) {
                foreach ($assignments as $a) {
                    $q->orWhere(fn ($q) => $q->where('classroom_id', $a->classroom_id)->where('subject_id', $a->subject_id));
                }
                $q->orWhereRaw('1 = 0');
            })
            ->withCount(['grades as entered_count' => fn ($q) => $q->where(fn ($q) => $q->whereNotNull('score')->orWhere('is_absent', true))])
            ->orderByDesc('held_on')->orderByDesc('id')
            ->get()
            ->groupBy(fn (Evaluation $e) => $e->classroom_id.'-'.$e->subject_id) : collect();

        $sizes = Student::whereIn('classroom_id', $assignments->pluck('classroom_id'))
            ->selectRaw('classroom_id, count(*) as n')->groupBy('classroom_id')->pluck('n', 'classroom_id');

        return view('enseignant.notes.index', compact('term', 'assignments', 'evaluations', 'sizes'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'assignment' => ['required', 'integer'],
            'kind' => ['required', Rule::enum(EvaluationKind::class)],
            'title' => ['nullable', 'string', 'max:80'],
            'held_on' => ['required', 'date'],
        ]);

        $assignment = ClassroomSubject::with('classroom')->findOrFail($data['assignment']);
        abort_unless(EvaluationPolicy::canEnterGrades($request->user(), $assignment), 403);

        $term = Term::current();
        abort_if(! $term, 422, 'Aucun trimestre en cours.');
        if ($term->isValidatedFor($assignment->classroom_id)) {
            throw ValidationException::withMessages(['assignment' => 'Les résultats de ce trimestre sont déjà validés pour cette classe.']);
        }

        $evaluation = new Evaluation([
            'kind' => $data['kind'],
            'title' => $data['title'] ?? null,
            'held_on' => $data['held_on'],
        ]);
        $evaluation->classroom_id = $assignment->classroom_id;
        $evaluation->subject_id = $assignment->subject_id;
        $evaluation->term_id = $term->id;
        $evaluation->scale = $assignment->classroom->cycle->gradingScale();
        $evaluation->created_by = $request->user()->id;
        $evaluation->save();

        return redirect()->route('enseignant.evaluations.show', $evaluation);
    }

    public function show(Evaluation $evaluation): View
    {
        $this->authorize('view', $evaluation); // en lecture seule une fois les résultats validés
        $evaluation->load(['classroom', 'subject', 'term']);

        $students = Student::where('classroom_id', $evaluation->classroom_id)->orderBy('last_name')->orderBy('first_name')->get();
        $grades = $evaluation->grades()->get()->keyBy('student_id');
        $assignment = $evaluation->assignment();

        return view('enseignant.notes.saisie', [
            'evaluation' => $evaluation,
            'students' => $students,
            'grades' => $grades,
            'coefficient' => $assignment?->coefficient,
            'stats' => $this->stats($evaluation, $students->count()),
        ]);
    }

    /**
     * Enregistre les notes. Appelé par le formulaire (tout d'un coup) et par
     * l'enregistrement automatique (JSON, une ou plusieurs notes à la fois).
     */
    public function update(Request $request, Evaluation $evaluation): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $evaluation);

        $input = $request->input('notes', []);
        if (! is_array($input) || count($input) > 200) {
            throw ValidationException::withMessages(['notes' => 'Saisie invalide.']);
        }

        // Seuls les élèves actuellement dans la classe peuvent recevoir une note.
        $allowed = Student::where('classroom_id', $evaluation->classroom_id)->pluck('id')->flip();
        $errors = [];
        $rows = [];
        foreach ($input as $studentId => $raw) {
            if (! is_scalar($raw) && $raw !== null) {
                $errors["notes.$studentId"] = 'Note invalide.';

                continue;
            }
            if (! ctype_digit((string) $studentId) || ! isset($allowed[(int) $studentId])) {
                abort(403, 'Élève hors de la classe.');
            }
            $parsed = Note::parse($raw === null ? null : (string) $raw);
            if (isset($parsed['invalid']) || (isset($parsed['score']) && $parsed['score'] > $evaluation->scale)) {
                $errors["notes.$studentId"] = 'Note entre 0 et '.$evaluation->scale.', ou « abs ».';

                continue;
            }
            $rows[(int) $studentId] = $parsed;
        }

        DB::transaction(function () use ($rows, $evaluation, $request) {
            foreach ($rows as $studentId => $parsed) {
                if (isset($parsed['empty'])) {
                    Grade::where('evaluation_id', $evaluation->id)->where('student_id', $studentId)->delete();

                    continue;
                }
                $grade = Grade::firstOrNew(['evaluation_id' => $evaluation->id, 'student_id' => $studentId]);
                $grade->score = $parsed['score'] ?? null;
                $grade->is_absent = isset($parsed['absent']);
                $grade->recorded_by = $request->user()->id;
                $grade->save();
            }
        });

        $evaluation->touch();
        $stats = $this->stats($evaluation, $allowed->count());

        if ($request->expectsJson()) {
            return response()->json(['saved' => array_keys($rows), 'errors' => $errors] + $stats, $errors ? 422 : 200);
        }
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        return redirect()->route('enseignant.evaluations.show', $evaluation)->with('status', 'Notes enregistrées.');
    }

    public function destroy(Evaluation $evaluation): RedirectResponse
    {
        $this->authorize('delete', $evaluation);
        // Garde-fou : on ne supprime qu'une évaluation sans aucune note (création par erreur).
        if ($evaluation->grades()->exists()) {
            return back()->withErrors(['evaluation' => 'Videz d\'abord les notes de cette évaluation pour pouvoir la supprimer.']);
        }
        $evaluation->delete();

        return redirect()->route('enseignant.notes')->with('status', 'Évaluation supprimée.');
    }

    /** Progression de la saisie et moyenne provisoire de la classe. */
    private function stats(Evaluation $evaluation, int $classSize): array
    {
        $grades = $evaluation->grades()->whereHas('student', fn ($q) => $q->where('classroom_id', $evaluation->classroom_id))->get();
        $scored = $grades->whereNotNull('score')->where('is_absent', false)->pluck('score');

        return [
            'entered' => $grades->filter(fn (Grade $g) => $g->is_absent || $g->score !== null)->count(),
            'total' => $classSize,
            'average' => $scored->isEmpty() ? null : Note::format($scored->avg(), 1),
            'scale' => $evaluation->scale,
            'saved_at' => $evaluation->fresh()->updated_at?->toIso8601String(),
        ];
    }
}
