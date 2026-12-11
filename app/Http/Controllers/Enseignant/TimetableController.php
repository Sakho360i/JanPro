<?php

namespace App\Http\Controllers\Enseignant;

use App\Http\Controllers\Controller;
use App\Models\SchoolYear;
use App\Models\TimetableSlot;
use App\Services\Timetable\Timetable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Emploi du temps personnel de l'enseignant connecté. */
class TimetableController extends Controller
{
    public function __invoke(Request $request): View
    {
        $today = Carbon::today();
        $slots = TimetableSlot::ofYear(SchoolYear::current())->where('teacher_id', $request->user()->id)
            ->with(['classroom', 'subject', 'room'])->get();
        $grid = Timetable::grid($slots);
        $todayDay = Timetable::schoolDay($today);

        return view('enseignant.emploi', [
            'today' => $today,
            'todayDay' => $todayDay,
            'grid' => $grid,
            'hours' => $slots->count(),
            'classes' => $slots->pluck('classroom.name')->unique()->sort()->values(),
        ]);
    }
}
