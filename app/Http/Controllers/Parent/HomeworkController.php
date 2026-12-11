<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\LessonEntry;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Devoirs à faire et dernières séances, pour chaque enfant du parent connecté. */
class HomeworkController extends Controller
{
    public function __invoke(Request $request, ?Student $student = null): View
    {
        $today = Carbon::today();
        $children = Student::query()->visibleTo($request->user())->with('classroom')->orderBy('first_name')->get();
        if ($student) {
            // Un parent ne voit que ses propres enfants (404 pour ne rien révéler).
            abort_unless($children->contains($student), 404);
        }
        $child = $student ? $children->firstWhere('id', $student->id) : $children->first();

        $homework = collect();
        $lessons = collect();
        if ($child?->classroom_id) {
            $horizon = $today->copy()->addDays((int) config('cahier.parent_horizon_days'));
            $homework = LessonEntry::query()
                ->forClassroom($child->classroom_id)
                ->with('assignment.subject')
                ->homeworkDueBetween($today->toDateString(), $horizon->toDateString())
                ->orderBy('homework_due_on')->orderBy('id')
                ->get()
                ->groupBy(fn (LessonEntry $e) => $e->homework_due_on->toDateString());

            $lessons = LessonEntry::query()
                ->forClassroom($child->classroom_id)
                ->with('assignment.subject')
                ->whereDate('held_on', '>=', $today->copy()->subDays(7)->toDateString())
                ->whereDate('held_on', '<=', $today->toDateString())
                ->orderByDesc('held_on')->orderByDesc('id')
                ->get();
        }

        return view('parent.devoirs', compact('today', 'children', 'child', 'homework', 'lessons'));
    }
}
