<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EnrolmentSource;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\EnrolmentApplication;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Services\Enrolment\ApplicationIntake;
use App\Services\Enrolment\SchoolYears;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Réinscriptions pour l'année suivante, classe par classe (direction et secrétariat). */
class ReenrolmentController extends Controller
{
    public function index(Request $request, SchoolYears $years, ApplicationIntake $intake): View
    {
        $this->authorize('create', EnrolmentApplication::class);
        $current = SchoolYear::current();
        $next = $years->next();
        $classrooms = $current ? $current->classrooms()->withCount('students')->get()
            ->sortBy(fn (Classroom $c) => [array_search($c->level, $years->levels(), true), $c->name])->values() : collect();

        $classroom = null;
        $rows = collect();
        if ($next && $request->filled('classe')) {
            $classroom = $classrooms->firstWhere('id', (int) $request->input('classe'));
            abort_unless($classroom, 404);
            $rows = $classroom->students()->with('guardians.user')->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Student $s) => [
                    'student' => $s,
                    'application' => $intake->existingReenrolment($s, $next),
                ]);
        }

        return view('admin.inscriptions.reenrolment', [
            'current' => $current,
            'next' => $next,
            'classrooms' => $classrooms,
            'classroom' => $classroom,
            'rows' => $rows,
            'nextLevel' => $classroom ? $years->nextLevel($classroom->level) : null,
            'levels' => $years->levels(),
        ]);
    }

    public function store(Request $request, SchoolYears $years, ApplicationIntake $intake): RedirectResponse
    {
        $this->authorize('create', EnrolmentApplication::class);
        $next = $years->next();
        abort_unless($next, 404);
        $data = $request->validate([
            'classe' => ['required', 'integer', Rule::exists('classrooms', 'id')->where('school_year_id', SchoolYear::current()?->id)],
            'students' => ['required', 'array', 'max:80'],
            'students.*' => ['integer'],
            'level' => ['required', Rule::in($years->levels())],
        ], ['students.required' => 'Cochez au moins un élève.'], ['level' => 'niveau']);

        $created = 0;
        Student::where('classroom_id', $data['classe'])->whereIn('id', $data['students'])->with('guardians.user')
            ->each(function (Student $student) use ($intake, $next, $data, $request, &$created) {
                if (! $intake->existingReenrolment($student, $next)) {
                    $intake->reenrol($student, $next, $data['level'], EnrolmentSource::Secretariat, $request->user());
                    $created++;
                }
            });

        return redirect()->route('admin.reinscriptions.index', ['classe' => $data['classe']])
            ->with('status', "{$created} dossier(s) de réinscription créé(s) pour {$next->label}. Validez-les dans la file des inscriptions.");
    }

    /** Ouvre l'année suivante (mêmes classes et mensualités). Direction seule. */
    public function prepareYear(Request $request, SchoolYears $years): RedirectResponse
    {
        abort_unless($request->user()->hasRole(Role::Admin), 403);
        $next = $years->prepareNext();

        return redirect()->route('admin.reinscriptions.index')->with('status', $next
            ? "Année {$next->label} ouverte aux inscriptions et réinscriptions."
            : 'Aucune année en cours : impossible de préparer la suivante.');
    }
}
