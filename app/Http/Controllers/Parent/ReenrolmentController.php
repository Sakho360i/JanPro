<?php

namespace App\Http\Controllers\Parent;

use App\Enums\EnrolmentSource;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Enrolment\ApplicationIntake;
use App\Services\Enrolment\SchoolYears;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Demande de réinscription par le parent, pour ses propres enfants uniquement. */
class ReenrolmentController extends Controller
{
    public function index(Request $request, SchoolYears $years, ApplicationIntake $intake): View
    {
        $next = $years->next();
        $children = Student::query()->visibleTo($request->user())->with('classroom')->orderBy('first_name')->get()
            ->map(fn (Student $s) => [
                'student' => $s,
                'level' => $years->nextLevel($s->classroom?->level),
                'application' => $next ? $intake->existingReenrolment($s, $next) : null,
            ]);

        return view('parent.reinscriptions', compact('next', 'children'));
    }

    public function store(Request $request, Student $student, SchoolYears $years, ApplicationIntake $intake): RedirectResponse
    {
        // Même règle que la fiche élève : uniquement un enfant rattaché à ce compte.
        $this->authorize('view', $student);
        $next = $years->next();
        $level = $years->nextLevel($student->classroom?->level);
        abort_unless($next && $level, 404);

        if (! $intake->existingReenrolment($student, $next)) {
            $intake->reenrol($student, $next, $level, EnrolmentSource::Parent, $request->user());
        }

        return redirect()->route('parent.reinscriptions.index')
            ->with('status', "Demande de réinscription de {$student->first_name} en {$level} envoyée au secrétariat.");
    }
}
