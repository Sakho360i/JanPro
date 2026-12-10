<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\JustificationStatus;
use App\Http\Controllers\Controller;
use App\Models\AbsenceJustification;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\SchoolYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Vie scolaire : suivi des appels, des absences et des justificatifs (direction et secrétariat). */
class AbsenceController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', AttendanceSession::class);
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $day = $request->filled('date') ? Carbon::parse($request->string('date')) : Carbon::today();

        $year = SchoolYear::current();
        $classrooms = Classroom::where('school_year_id', $year?->id)->withCount('students')->orderBy('id')->get();
        $sessions = AttendanceSession::with('teacher:id,name')
            ->whereDate('date', $day->toDateString())
            ->withCount([
                'records as present_count' => fn ($q) => $q->where('status', AttendanceStatus::Present),
                'records as absent_count' => fn ($q) => $q->where('status', AttendanceStatus::Absent),
                'records as late_count' => fn ($q) => $q->where('status', AttendanceStatus::Retard),
            ])
            ->get()->keyBy('classroom_id');

        $missing = AttendanceRecord::with(['student.classroom', 'justification'])
            ->whereDate('date', $day->toDateString())
            ->where('status', '!=', AttendanceStatus::Present)
            ->get()
            ->sortBy(fn ($r) => [$r->student->classroom?->id, $r->student->last_name])
            ->values();

        $pendingQuery = AbsenceJustification::where('status', JustificationStatus::EnAttente);
        $pendingCount = (clone $pendingQuery)->count();
        $pending = $pendingQuery->with(['record.student.classroom', 'author:id,name'])->oldest()->limit(15)->get();

        // Élèves les plus absents sur 30 jours (absences non justifiées comptées à part).
        $since = $day->copy()->subDays(30)->toDateString();
        $frequent = AttendanceRecord::query()
            ->join('students', 'students.id', '=', 'attendance_records.student_id')
            ->leftJoin('classrooms', 'classrooms.id', '=', 'students.classroom_id')
            ->leftJoin('absence_justifications as j', 'j.attendance_record_id', '=', 'attendance_records.id')
            ->where('attendance_records.status', AttendanceStatus::Absent)
            ->whereBetween('attendance_records.date', [$since, $day->toDateString()])
            ->groupBy('students.id', 'students.first_name', 'students.last_name', 'classrooms.name')
            ->select('students.id', 'students.first_name', 'students.last_name', 'classrooms.name as classroom_name')
            ->selectRaw('count(*) as absences')
            ->selectRaw("sum(case when j.status = 'acceptee' then 0 else 1 end) as unjustified")
            ->having(DB::raw('count(*)'), '>=', 2)
            ->orderByDesc('absences')->orderBy('students.last_name')
            ->limit(10)->get();

        return view('admin.absences.index', [
            'day' => $day,
            'classrooms' => $classrooms,
            'sessions' => $sessions,
            'missing' => $missing,
            'pending' => $pending,
            'pendingCount' => $pendingCount,
            'frequent' => $frequent,
        ]);
    }

    public function review(Request $request, AttendanceRecord $record): RedirectResponse
    {
        $record->load('justification', 'student');
        $this->authorize('review', $record);
        $data = $request->validate([
            'decision' => ['required', Rule::in([JustificationStatus::Acceptee->value, JustificationStatus::Refusee->value])],
        ]);

        $justification = $record->justification;
        $justification->status = JustificationStatus::from($data['decision']);
        $justification->reviewed_by = $request->user()->id;
        $justification->reviewed_at = now();
        $justification->save();

        return back()->with('status', sprintf(
            '%s du %s : %s.',
            $record->student->full_name,
            $record->date->format('d/m'),
            $justification->status === JustificationStatus::Acceptee ? 'absence justifiée' : 'justificatif refusé',
        ));
    }
}
