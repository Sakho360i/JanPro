<?php

namespace App\Http\Controllers\Enseignant;

use App\Enums\HomeworkKind;
use App\Http\Controllers\Controller;
use App\Models\ClassroomSubject;
use App\Models\LessonEntry;
use App\Models\LogbookVisa;
use App\Policies\EvaluationPolicy;
use App\Services\Logbook\LogbookWeek;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Cahier de textes côté enseignant (mobile) : séances et travail à faire. */
class LogbookController extends Controller
{
    public function index(Request $request): View
    {
        $today = Carbon::today();
        $assignments = $this->assignments($request);
        $classroomIds = $assignments->pluck('classroom_id')->unique();

        $recent = LessonEntry::query()
            ->with(['assignment.classroom', 'assignment.subject'])
            ->whereIn('classroom_subject_id', $assignments->pluck('id'))
            ->orderByDesc('held_on')->orderByDesc('id')
            ->limit(10)
            ->get();

        // Tout le travail déjà donné à ces classes (toutes matières), pour
        // éviter d'empiler les devoirs le même jour.
        $upcoming = LessonEntry::query()
            ->with(['assignment.classroom', 'assignment.subject'])
            ->whereHas('assignment', fn ($q) => $q->whereIn('classroom_id', $classroomIds))
            ->homeworkDueBetween($today->toDateString(), $today->copy()->addDays(13)->toDateString())
            ->orderBy('homework_due_on')
            ->get()
            ->groupBy(fn (LessonEntry $e) => $e->assignment->classroom->name);

        $locked = $this->lockedWeeks($recent);

        return view('enseignant.cahier.index', [
            'today' => $today,
            'assignments' => $assignments,
            'selected' => (int) $request->query('matiere', old('assignment', $assignments->first()?->id)),
            'recent' => $recent,
            'upcoming' => $upcoming,
            'locked' => $locked,
            'kinds' => HomeworkKind::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $assignment = ClassroomSubject::with(['classroom', 'subject'])->findOrFail($data['assignment']);
        abort_unless(EvaluationPolicy::canEnterGrades($request->user(), $assignment), 403);
        $this->ensureWeekOpen($assignment->classroom_id, $data['held_on']);

        $entry = new LessonEntry($this->attributes($data));
        $entry->classroom_subject_id = $assignment->id;
        $entry->created_by = $request->user()->id;
        $entry->save();

        return redirect()->route('enseignant.cahier.index', ['matiere' => $assignment->id])->with('status', sprintf(
            'Séance du %s enregistrée (%s · %s).%s',
            $entry->held_on->format('d/m'),
            $assignment->subject->name,
            $assignment->classroom->name,
            $entry->hasHomework() ? ' Les parents voient le travail à faire.' : '',
        ));
    }

    public function edit(Request $request, LessonEntry $entry): View
    {
        $entry->load(['assignment.classroom', 'assignment.subject']);
        $this->authorize('update', $entry);

        return view('enseignant.cahier.edit', ['entry' => $entry, 'kinds' => HomeworkKind::cases(), 'today' => Carbon::today()]);
    }

    public function update(Request $request, LessonEntry $entry): RedirectResponse
    {
        $entry->load('assignment');
        $this->authorize('update', $entry);
        $data = $this->validated($request, $entry);
        $this->ensureWeekOpen($entry->assignment->classroom_id, $data['held_on']);

        $entry->update($this->attributes($data));

        return redirect()->route('enseignant.cahier.index', ['matiere' => $entry->classroom_subject_id])
            ->with('status', 'Séance modifiée.');
    }

    public function destroy(Request $request, LessonEntry $entry): RedirectResponse
    {
        $entry->load('assignment');
        $this->authorize('delete', $entry);
        $entry->delete();

        return redirect()->route('enseignant.cahier.index', ['matiere' => $entry->classroom_subject_id])
            ->with('status', 'Séance supprimée.');
    }

    private function assignments(Request $request)
    {
        return ClassroomSubject::with(['classroom', 'subject'])
            ->where('teacher_id', $request->user()->id)
            ->get()
            ->sortBy(fn ($a) => [$a->classroom->name, $a->subject->position, $a->subject->name])
            ->values();
    }

    private function validated(Request $request, ?LessonEntry $entry): array
    {
        $today = Carbon::today();
        $earliest = $today->copy()->subDays((int) config('cahier.late_entry_days'));
        if ($entry && $entry->held_on->lt($earliest)) {
            $earliest = $entry->held_on->copy();
        }

        return $request->validate([
            'assignment' => [$entry ? 'exclude' : 'required', 'integer'],
            'held_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString(), 'after_or_equal:'.$earliest->toDateString()],
            'title' => ['required', 'string', 'max:120'],
            'content' => ['nullable', 'string', 'max:2000'],
            'homework' => ['nullable', 'required_with:homework_due_on,homework_kind', 'string', 'max:1000'],
            'homework_kind' => ['nullable', 'required_with:homework', Rule::enum(HomeworkKind::class)],
            'homework_due_on' => ['nullable', 'required_with:homework', 'date_format:Y-m-d', 'after:held_on', 'before_or_equal:'.$today->copy()->addDays(60)->toDateString()],
        ], [
            'held_on.before_or_equal' => 'Une séance ne peut pas être notée à l\'avance.',
            'held_on.after_or_equal' => 'Cette séance est trop ancienne : demandez à la direction.',
            'homework_due_on.after' => 'Le travail doit être à rendre après la séance.',
        ], [
            'held_on' => 'date de la séance',
            'title' => 'titre de la séance',
            'content' => 'contenu',
            'homework' => 'consigne',
            'homework_kind' => 'type de travail',
            'homework_due_on' => 'date de remise',
        ]);
    }

    private function attributes(array $data): array
    {
        $hasHomework = filled($data['homework'] ?? null);

        return [
            'held_on' => $data['held_on'],
            'title' => $data['title'],
            'content' => $data['content'] ?? null,
            'homework' => $hasHomework ? $data['homework'] : null,
            'homework_kind' => $hasHomework ? $data['homework_kind'] : null,
            'homework_due_on' => $hasHomework ? $data['homework_due_on'] : null,
        ];
    }

    private function ensureWeekOpen(int $classroomId, string $day): void
    {
        $monday = LogbookWeek::start(Carbon::parse($day));
        if (LogbookVisa::where('classroom_id', $classroomId)->whereDate('week_start', $monday->toDateString())->exists()) {
            throw ValidationException::withMessages(['held_on' => 'Cette semaine a déjà été visée par la direction.']);
        }
    }

    /** Semaines visées parmi les séances listées : clés « classe|lundi ». */
    private function lockedWeeks($entries): array
    {
        if ($entries->isEmpty()) {
            return [];
        }

        return LogbookVisa::query()
            ->whereIn('classroom_id', $entries->pluck('assignment.classroom_id')->unique())
            ->whereDate('week_start', '>=', LogbookWeek::start($entries->min('held_on'))->toDateString())
            ->get()
            ->mapWithKeys(fn (LogbookVisa $v) => [$v->classroom_id.'|'.$v->week_start->toDateString() => true])
            ->all();
    }
}
