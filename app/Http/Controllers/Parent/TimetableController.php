<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Timetable\Timetable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Emploi du temps de la classe de chaque enfant rattaché au compte parent. */
class TimetableController extends Controller
{
    public function __invoke(Request $request): View
    {
        $today = Carbon::today();
        $children = Student::query()->visibleTo($request->user())
            ->with(['classroom.timetableSlots' => fn ($q) => $q->with(['subject', 'teacher:id,name', 'room'])])
            ->orderBy('first_name')->get();

        return view('parent.emploi', [
            'today' => $today,
            'todayDay' => Timetable::schoolDay($today),
            'children' => $children->map(fn (Student $child) => [
                'child' => $child,
                'grid' => $child->classroom ? Timetable::grid($child->classroom->timetableSlots) : null,
            ]),
        ]);
    }
}
