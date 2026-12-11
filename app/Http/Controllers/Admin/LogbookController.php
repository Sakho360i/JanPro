<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\ClassroomSubject;
use App\Models\LessonEntry;
use App\Models\LogbookVisa;
use App\Models\SchoolYear;
use App\Services\Logbook\LogbookWeek;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Contrôle du cahier de textes par la direction et le secrétariat ; visa hebdomadaire. */
class LogbookController extends Controller
{
    public function index(Request $request): View
    {
        $today = Carbon::today();
        $monday = LogbookWeek::fromQuery($request->query('semaine'), $today);
        $sunday = $monday->copy()->addDays(6);
        $year = SchoolYear::current();
        $classrooms = $year ? $year->classrooms()->orderBy('cycle')->orderBy('name')->get() : collect();

        $week = LessonEntry::query()
            ->join('classroom_subject', 'classroom_subject.id', '=', 'lesson_entries.classroom_subject_id')
            ->whereDate('held_on', '>=', $monday->toDateString())->whereDate('held_on', '<=', $sunday->toDateString())
            ->groupBy('classroom_subject.classroom_id')
            ->selectRaw('classroom_subject.classroom_id, count(*) as lessons, sum(case when homework_due_on is not null then 1 else 0 end) as homework')
            ->get()->keyBy('classroom_id');

        $stale = $this->staleAssignments($classrooms->pluck('id'), $today)->groupBy('classroom_id');
        $assigned = ClassroomSubject::whereIn('classroom_id', $classrooms->pluck('id'))->whereNotNull('teacher_id')
            ->selectRaw('classroom_id, count(*) as n')->groupBy('classroom_id')->pluck('n', 'classroom_id');
        $visas = LogbookVisa::whereDate('week_start', $monday->toDateString())->get()->keyBy('classroom_id');

        $rows = $classrooms->map(fn (Classroom $c) => [
            'classroom' => $c,
            'lessons' => (int) ($week[$c->id]->lessons ?? 0),
            'homework' => (int) ($week[$c->id]->homework ?? 0),
            'assigned' => (int) ($assigned[$c->id] ?? 0),
            'stale' => $stale->get($c->id, collect()),
            'visa' => $visas->get($c->id),
        ]);

        return view('admin.cahier.index', [
            'monday' => $monday,
            'today' => $today,
            'rows' => $rows,
            'totals' => [
                'lessons' => $rows->sum('lessons'),
                'homework' => $rows->sum('homework'),
                'stale' => $rows->sum(fn ($r) => $r['stale']->count()),
                'visas' => $rows->filter(fn ($r) => $r['visa'])->count(),
            ],
        ]);
    }

    public function show(Request $request, Classroom $classroom): View
    {
        $today = Carbon::today();
        $monday = LogbookWeek::fromQuery($request->query('semaine'), $today);

        $entries = LessonEntry::query()
            ->forClassroom($classroom->id)
            ->with(['assignment.subject', 'author'])
            ->whereDate('held_on', '>=', $monday->toDateString())
            ->whereDate('held_on', '<=', $monday->copy()->addDays(6)->toDateString())
            ->orderBy('held_on')->orderBy('id')
            ->get()
            ->groupBy(fn (LessonEntry $e) => $e->held_on->toDateString());

        $subjects = ClassroomSubject::with(['subject', 'teacher'])->where('classroom_id', $classroom->id)->get()
            ->sortBy(fn ($a) => [$a->subject->position, $a->subject->name])->values();
        $last = LessonEntry::whereIn('classroom_subject_id', $subjects->pluck('id'))
            ->groupBy('classroom_subject_id')->selectRaw('classroom_subject_id, max(held_on) as last_on')
            ->pluck('last_on', 'classroom_subject_id');
        $staleIds = $this->staleAssignments(collect([$classroom->id]), $today)->pluck('id')->all();

        return view('admin.cahier.show', [
            'classroom' => $classroom,
            'monday' => $monday,
            'today' => $today,
            'days' => LogbookWeek::schoolDays($monday),
            'entries' => $entries,
            'subjects' => $subjects,
            'last' => $last,
            'staleIds' => $staleIds,
            'visa' => LogbookVisa::with('signer')->where('classroom_id', $classroom->id)->whereDate('week_start', $monday->toDateString())->first(),
            'canSign' => $request->user()->hasRole(Role::Admin),
        ]);
    }

    public function sign(Request $request, Classroom $classroom): RedirectResponse
    {
        abort_unless($request->user()->hasRole(Role::Admin), 403);
        $data = $request->validate([
            'semaine' => ['required', 'date_format:Y-m-d'],
            'comment' => ['nullable', 'string', 'max:255'],
        ], [], ['comment' => 'observation']);
        $monday = LogbookWeek::start(Carbon::createFromFormat('Y-m-d', $data['semaine']));
        abort_if($monday->gt(Carbon::today()), 422, 'Impossible de viser une semaine à venir.');

        $visa = LogbookVisa::firstOrNew(['classroom_id' => $classroom->id, 'week_start' => $monday->toDateString()]);
        $visa->classroom_id = $classroom->id;
        $visa->week_start = $monday;
        $visa->comment = $data['comment'] ?? null;
        $visa->signed_by = $request->user()->id;
        $visa->signed_at = now();
        $visa->save();

        return redirect()->route('admin.cahier.show', [$classroom, 'semaine' => $monday->toDateString()])
            ->with('status', 'Semaine visée. Les séances de cette semaine ne sont plus modifiables.');
    }

    public function unsign(Request $request, Classroom $classroom): RedirectResponse
    {
        abort_unless($request->user()->hasRole(Role::Admin), 403);
        $data = $request->validate(['semaine' => ['required', 'date_format:Y-m-d']]);
        $monday = LogbookWeek::start(Carbon::createFromFormat('Y-m-d', $data['semaine']));
        LogbookVisa::where('classroom_id', $classroom->id)->whereDate('week_start', $monday->toDateString())->delete();

        return redirect()->route('admin.cahier.show', [$classroom, 'semaine' => $monday->toDateString()])
            ->with('status', 'Visa retiré : les enseignants peuvent de nouveau modifier cette semaine.');
    }

    /**
     * Matières avec un enseignant affecté dont la dernière séance notée date de
     * plus de N jours (config cahier.stale_after_days), ou sans aucune séance.
     */
    private function staleAssignments($classroomIds, Carbon $today)
    {
        $limit = $today->copy()->subDays((int) config('cahier.stale_after_days'))->toDateString();

        return ClassroomSubject::query()
            ->with('subject')
            ->whereIn('classroom_id', $classroomIds)
            ->whereNotNull('teacher_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('lesson_entries')
                ->whereColumn('lesson_entries.classroom_subject_id', 'classroom_subject.id')
                ->whereDate('held_on', '>', $limit))
            ->get();
    }
}
