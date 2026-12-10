<?php

namespace App\Http\Controllers\Enseignant;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Services\Attendance\AttendanceTaker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Appel sur mobile (maquette page 3), utilisable hors-ligne grâce à public/js/appel.js. */
class AttendanceController extends Controller
{
    /** Un appel fait hors-ligne peut être envoyé jusqu'à 3 jours plus tard. */
    public const MAX_OFFLINE_DAYS = 3;

    public function index(Request $request): View
    {
        $today = Carbon::today();
        $classrooms = $request->user()->classrooms()->withCount('students')->orderBy('name')->get();
        $sessions = AttendanceSession::whereIn('classroom_id', $classrooms->pluck('id'))
            ->whereDate('date', $today->toDateString())
            ->withCount([
                'records as absent_count' => fn ($q) => $q->where('status', AttendanceStatus::Absent),
                'records as late_count' => fn ($q) => $q->where('status', AttendanceStatus::Retard),
            ])
            ->get()->keyBy('classroom_id');

        return view('enseignant.appel.index', compact('classrooms', 'sessions', 'today'));
    }

    public function show(Request $request, Classroom $classroom): View
    {
        $this->authorize('take', [AttendanceSession::class, $classroom]);
        $today = Carbon::today();

        $students = $classroom->students()->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'gender']);
        $todayRecords = AttendanceRecord::whereIn('student_id', $students->pluck('id'))
            ->whereDate('date', $today->toDateString())->get(['student_id', 'status', 'parent_notified_at']);
        $records = $todayRecords->pluck('status', 'student_id');
        $notified = $todayRecords->whereNotNull('parent_notified_at')->pluck('student_id')->flip();
        $session = AttendanceSession::where('classroom_id', $classroom->id)->whereDate('date', $today->toDateString())->first();

        return view('enseignant.appel.show', [
            'classroom' => $classroom,
            'students' => $students,
            'statuses' => $records,
            'notified' => $notified,
            'session' => $session,
            'today' => $today,
        ]);
    }

    public function store(Request $request, Classroom $classroom, AttendanceTaker $taker): JsonResponse|RedirectResponse
    {
        $this->authorize('take', [AttendanceSession::class, $classroom]);
        $today = Carbon::today();
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString(),
                'after_or_equal:'.$today->copy()->subDays(self::MAX_OFFLINE_DAYS)->toDateString()],
            'statuses' => ['required', 'array', 'min:1', 'max:200'],
            'statuses.*' => ['required', Rule::enum(AttendanceStatus::class)],
            'client_uuid' => ['nullable', 'uuid'],
            'taken_at' => ['nullable', 'date'],
        ], [
            'date.after_or_equal' => 'Cet appel est trop ancien pour être envoyé (plus de '.self::MAX_OFFLINE_DAYS.' jours).',
            'date.before_or_equal' => 'La date de l\'appel est dans le futur : vérifiez l\'heure du téléphone.',
        ]);

        $result = $taker->record(
            $classroom,
            $request->user(),
            Carbon::parse($data['date']),
            $data['statuses'],
            $data['client_uuid'] ?? null,
            isset($data['taken_at']) ? Carbon::parse($data['taken_at'])->setTimezone(config('app.timezone')) : null,
        );

        $plural = fn (int $n, string $word) => $n.' '.$word.($n > 1 ? 's' : '');
        $message = sprintf(
            'Appel de la %s enregistré : %s, %s, %s. %s',
            $classroom->name,
            $plural($result['present'], 'présent'), $plural($result['absent'], 'absent'), $plural($result['late'], 'retard'),
            match (true) {
                $result['replayed'] => 'Cet appel avait déjà été reçu.',
                $result['notified'] === 0 => 'Aucun nouveau parent à prévenir.',
                default => $plural($result['notified'], 'parent').' '.($result['notified'] > 1 ? 'prévenus' : 'prévenu').' par SMS.',
            },
        );

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'present' => $result['present'],
                'absent' => $result['absent'],
                'late' => $result['late'],
                'notified' => $result['notified'],
                'replayed' => $result['replayed'],
            ]);
        }

        return redirect()->route('enseignant.appel.index')->with('status', $message);
    }
}
