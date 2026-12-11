<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\ClassroomSubject;
use App\Models\Room;
use App\Models\SchoolYear;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\Timetable\Timetable;
use App\Services\Timetable\TimetablePlanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Emplois du temps côté école (direction et secrétariat) : grilles par classe, enseignant et salle. */
class TimetableController extends Controller
{
    public function __construct(private TimetablePlanner $planner) {}

    /** Vue d'ensemble : heures placées par classe. */
    public function index(Request $request): View|RedirectResponse
    {
        // Sélecteur de classe sans JavaScript.
        if ($request->filled('classe') && ($c = Classroom::find($request->integer('classe')))) {
            return redirect()->route('admin.emplois.classe', $c);
        }
        $year = SchoolYear::current();
        $classes = Classroom::where('school_year_id', $year?->id)->orderBy('id')
            ->withCount(['timetableSlots as placed', 'timetableSlots as without_teacher' => fn ($q) => $q->whereNull('teacher_id')])
            ->get()
            ->each(function (Classroom $c) {
                $c->expected = array_sum(Timetable::weeklyHours($c));
            });

        return view('admin.emplois.index', [
            'classes' => $classes,
            'placed' => $classes->sum('placed'),
            'expected' => $classes->sum('expected'),
            'withoutTeacher' => $classes->sum('without_teacher'),
            'teachers' => User::where('role', Role::Enseignant)->count(),
            'open' => Timetable::regularOpenCount(),
        ]);
    }

    /** Grille d'une classe, avec le panneau de saisie du créneau choisi (?jour=&creneau=). */
    public function classroom(Request $request, Classroom $classroom): View
    {
        $request->validate([
            'jour' => ['nullable', 'integer', Rule::in(array_keys(Timetable::days()))],
            'creneau' => ['nullable', 'integer', Rule::in(array_keys(Timetable::periods()))],
        ]);

        $slots = $classroom->timetableSlots()->with(['subject', 'teacher', 'room'])->get();
        $assignments = ClassroomSubject::with(['subject', 'teacher'])->where('classroom_id', $classroom->id)
            ->get()->sortBy(fn ($cs) => $cs->subject->position)->values();

        // Heures placées par matière, comparées au volume horaire prévu.
        $expected = Timetable::weeklyHours($classroom);
        $placedBySubject = $slots->countBy('subject_id');
        $hours = $assignments->map(fn ($cs) => [
            'subject' => $cs->subject,
            'teacher' => $cs->teacher,
            'placed' => $placedBySubject->get($cs->subject_id, 0),
            'expected' => $expected[$cs->subject->name] ?? null,
        ]);

        $edit = null;
        $day = $request->integer('jour');
        $period = $request->integer('creneau');
        if ($day && $period && Timetable::isOpen($day, $period)) {
            $periods = array_values(array_filter([$period, Timetable::next($day, $period)]));
            $edit = [
                'day' => $day,
                'period' => $period,
                'canDouble' => count($periods) > 1,
                'slot' => $slots->first(fn ($s) => $s->weekday === $day && $s->period === $period),
                'busy' => $this->planner->busy($classroom, $day, [$period]),
            ];
        }

        return view('admin.emplois.classe', [
            'classroom' => $classroom,
            'grid' => Timetable::grid($slots),
            'hours' => $hours,
            'placed' => $slots->count(),
            'expected' => array_sum($expected),
            'edit' => $edit,
            'teachers' => User::where('role', Role::Enseignant)->orderBy('name')->get(['id', 'name']),
            'rooms' => Room::orderBy('name')->get(),
            'classes' => Classroom::where('school_year_id', $classroom->school_year_id)->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function save(Request $request, Classroom $classroom): RedirectResponse
    {
        $data = $request->validate([
            'jour' => ['required', 'integer', Rule::in(array_keys(Timetable::days()))],
            'creneau' => ['required', 'integer', Rule::in(array_keys(Timetable::periods()))],
            'duree' => ['required', 'integer', 'between:1,'.config('emplois.max_duration', 2)],
            'matiere' => ['required', 'integer', 'exists:subjects,id'],
            // « matiere » = enseignant de la matière dans la classe, « aucun » = à affecter.
            'enseignant' => ['required', 'string', 'max:20'],
            'salle' => ['nullable', 'integer', 'exists:rooms,id'],
        ], [], ['matiere' => 'matière', 'duree' => 'durée', 'salle' => 'salle', 'enseignant' => 'enseignant']);

        $subject = Subject::findOrFail($data['matiere']);
        $teacher = match ($data['enseignant']) {
            'matiere' => ClassroomSubject::where('classroom_id', $classroom->id)->where('subject_id', $subject->id)->first()?->teacher,
            'aucun' => null,
            default => User::where('role', Role::Enseignant)->find((int) $data['enseignant'])
                ?? throw ValidationException::withMessages(['enseignant' => 'Enseignant introuvable.']),
        };
        $room = isset($data['salle']) ? Room::find($data['salle']) : null;

        $this->planner->place($classroom, (int) $data['jour'], (int) $data['creneau'], (int) $data['duree'], $subject, $teacher, $room, $request->user());

        return redirect()->route('admin.emplois.classe', $classroom)->with('status',
            $subject->name.' placé le '.mb_strtolower(Timetable::days()[$data['jour']]).', '.Timetable::range((int) $data['creneau'], (int) $data['duree'])
            .($teacher ? ' avec '.$teacher->name : ' (enseignant à affecter)').'.');
    }

    public function destroy(Request $request, Classroom $classroom): RedirectResponse
    {
        $data = $request->validate([
            'jour' => ['required', 'integer', Rule::in(array_keys(Timetable::days()))],
            'creneau' => ['required', 'integer', Rule::in(array_keys(Timetable::periods()))],
        ]);
        $removed = $this->planner->remove($classroom, (int) $data['jour'], (int) $data['creneau']);

        return redirect()->route('admin.emplois.classe', $classroom)
            ->with('status', $removed ? 'Séance du '.Timetable::describe((int) $data['jour'], (int) $data['creneau']).' retirée.' : 'Ce créneau était déjà libre.');
    }

    /** Charge horaire de chaque enseignant. */
    public function teachers(): View
    {
        $year = SchoolYear::current();
        $teachers = User::where('role', Role::Enseignant)->orderBy('name')->get();
        $slots = TimetableSlot::ofYear($year)->whereNotNull('teacher_id')->with('classroom:id,name')->get()->groupBy('teacher_id');

        $rows = $teachers->map(fn (User $t) => [
            'teacher' => $t,
            'hours' => $slots->get($t->id)?->count() ?? 0,
            'classes' => $slots->get($t->id)?->pluck('classroom.name')->unique()->values() ?? collect(),
        ]);

        return view('admin.emplois.enseignants', ['rows' => $rows]);
    }

    public function teacher(User $teacher): View
    {
        abort_unless($teacher->role === Role::Enseignant, 404);
        $slots = TimetableSlot::ofYear(SchoolYear::current())->where('teacher_id', $teacher->id)
            ->with(['classroom', 'subject', 'room'])->get();

        return view('admin.emplois.enseignant', [
            'teacher' => $teacher,
            'grid' => Timetable::grid($slots),
            'hours' => $slots->count(),
        ]);
    }

    /** Salles : occupation et gestion. */
    public function rooms(): View
    {
        $year = SchoolYear::current();
        $rooms = Room::orderBy('name')->withCount(['timetableSlots as hours' => fn ($q) => $q->ofYear($year)])->get();

        return view('admin.emplois.salles', ['rooms' => $rooms, 'open' => Timetable::regularOpenCount()]);
    }

    public function room(Room $room): View
    {
        $slots = $room->timetableSlots()->ofYear(SchoolYear::current())->with(['classroom', 'subject', 'teacher'])->get();

        return view('admin.emplois.salle', ['room' => $room, 'grid' => Timetable::grid($slots), 'hours' => $slots->count()]);
    }

    public function storeRoom(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', 'unique:rooms,name'],
            'capacity' => ['nullable', 'integer', 'between:1,500'],
        ], [], ['name' => 'nom', 'capacity' => 'capacité']);
        Room::create(['name' => trim($data['name']), 'capacity' => $data['capacity'] ?? null]);

        return redirect()->route('admin.emplois.salles')->with('status', 'Salle « '.trim($data['name']).' » ajoutée.');
    }

    public function destroyRoom(Room $room): RedirectResponse
    {
        $hours = $room->timetableSlots()->count();
        $room->delete(); // les séances gardent leur place, sans salle

        return redirect()->route('admin.emplois.salles')->with('status', 'Salle « '.$room->name.' » supprimée'
            .($hours ? ' : '.$hours.' heure(s) de cours sont maintenant sans salle.' : '.'));
    }
}
