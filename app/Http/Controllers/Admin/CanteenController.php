<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\FeeKind;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\CanteenMeal;
use App\Models\CanteenMenu;
use App\Models\CanteenSubscription;
use App\Models\Classroom;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Services\Canteen\CanteenCalendar;
use App\Services\Canteen\CanteenRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Cantine côté école (direction et secrétariat) : vue d'ensemble, menus, inscrits, pointage. */
class CanteenController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['semaine' => ['nullable', 'date_format:Y-m-d']]);
        $today = Carbon::today();
        $monday = CanteenCalendar::weekStart($request->filled('semaine') ? Carbon::parse($request->string('semaine')) : $today);

        $active = CanteenSubscription::activeOn($today)->count();
        $servedToday = CanteenMeal::whereDate('date', $today->toDateString())->count();
        $absentSubscribed = AttendanceRecord::whereDate('date', $today->toDateString())
            ->where('status', AttendanceStatus::Absent)
            ->whereIn('student_id', CanteenSubscription::activeOn($today)->select('student_id'))
            ->count();

        $period = $today->format('Y-m');
        $invoiced = (int) Fee::ofKind(FeeKind::Cantine)->where('period', $period)->sum('amount');
        $collected = (int) Payment::whereHas('fee', fn ($q) => $q->ofKind(FeeKind::Cantine)->where('period', $period))->sum('amount');

        $year = SchoolYear::current();
        $byClass = Classroom::where('school_year_id', $year?->id)->orderBy('id')
            ->withCount([
                'students as subscribed_count' => fn ($q) => $q->whereHas('canteenSubscriptions', fn ($s) => $s->activeOn($today)),
                'students as served_count' => fn ($q) => $q->whereHas('canteenMeals', fn ($m) => $m->whereDate('date', $today->toDateString())),
            ])
            ->get()
            ->filter(fn ($c) => $c->subscribed_count > 0);

        $allergies = CanteenSubscription::activeOn($today)->whereNotNull('allergies')
            ->with('student.classroom')->get()
            ->sortBy(fn ($s) => [$s->student->classroom?->id, $s->student->last_name])->values();

        return view('admin.cantine.index', [
            'today' => $today,
            'isServiceDay' => CanteenCalendar::isServiceDay($today),
            'monday' => $monday,
            'days' => CanteenCalendar::serviceDays($monday),
            'menus' => CanteenCalendar::menus($monday),
            'active' => $active,
            'servedToday' => $servedToday,
            'absentSubscribed' => $absentSubscribed,
            'invoiced' => $invoiced,
            'collected' => $collected,
            'byClass' => $byClass,
            'allergies' => $allergies,
            'prices' => config('cantine.monthly_price'),
        ]);
    }

    /** Enregistre les menus d'une semaine. Un plat principal vide supprime le menu du jour. */
    public function saveMenus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'semaine' => ['required', 'date_format:Y-m-d'],
            'menus' => ['required', 'array', 'max:7'],
            'menus.*.starter' => ['nullable', 'string', 'max:120'],
            'menus.*.main' => ['nullable', 'string', 'max:120'],
            'menus.*.dessert' => ['nullable', 'string', 'max:120'],
            'menus.*.allergens' => ['nullable', 'string', 'max:120'],
        ], [], ['menus.*.main' => 'plat', 'menus.*.starter' => 'entrée', 'menus.*.dessert' => 'dessert', 'menus.*.allergens' => 'allergènes']);

        $monday = CanteenCalendar::weekStart(Carbon::parse($data['semaine']));
        $allowed = collect(CanteenCalendar::serviceDays($monday))->map->toDateString()->all();

        DB::transaction(function () use ($data, $allowed, $request) {
            foreach ($data['menus'] as $date => $fields) {
                if (! in_array($date, $allowed, true)) {
                    continue; // jour hors de la semaine ou sans service : ignoré
                }
                if (blank($fields['main'] ?? null)) {
                    CanteenMenu::whereDate('date', $date)->delete();

                    continue;
                }
                $menu = CanteenMenu::whereDate('date', $date)->first() ?? new CanteenMenu(['date' => $date]);
                $menu->fill(collect($fields)->only(['starter', 'main', 'dessert', 'allergens'])->map(fn ($v) => blank($v) ? null : trim($v))->all());
                $menu->updated_by = $request->user()->id;
                $menu->save();
            }
        });

        return redirect()->route('admin.cantine.index', ['semaine' => $monday->toDateString()])
            ->with('status', 'Menus de la semaine du '.$monday->format('d/m').' enregistrés. Les parents les voient dans leur application.');
    }

    public function subscriptions(Request $request): View
    {
        $request->validate(['q' => ['nullable', 'string', 'max:80'], 'eleve' => ['nullable', 'string', 'max:80']]);
        $today = Carbon::today();

        $subs = CanteenSubscription::query()->open($today)
            ->join('students', 'students.id', '=', 'canteen_subscriptions.student_id')
            ->leftJoin('classrooms', 'classrooms.id', '=', 'students.classroom_id')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $this->search($w, $request->string('q'))))
            ->select('canteen_subscriptions.*')
            ->orderBy('classrooms.id')->orderBy('students.last_name')->orderBy('students.first_name')
            ->with('student.classroom')
            ->paginate(30)->withQueryString();

        $candidates = collect();
        if ($request->filled('eleve')) {
            $candidates = Student::query()
                ->whereNotNull('classroom_id')
                ->whereDoesntHave('canteenSubscriptions', fn ($q) => $q->open($today))
                ->where(fn ($w) => $this->search($w, $request->string('eleve')))
                ->with('classroom')->orderBy('last_name')->limit(8)->get();
        }

        return view('admin.cantine.inscrits', [
            'subs' => $subs,
            'candidates' => $candidates,
            'today' => $today,
            'monthEnd' => $today->copy()->endOfMonth(),
        ]);
    }

    public function subscribe(Request $request, CanteenRegistry $registry): RedirectResponse
    {
        $today = Carbon::today();
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->copy()->startOfMonth()->toDateString()],
            'allergies' => ['nullable', 'string', 'max:255'],
        ], ['starts_on.after_or_equal' => 'La cantine ne peut pas démarrer avant le 1er du mois en cours.'], ['starts_on' => 'date de début', 'allergies' => 'allergies']);

        $student = Student::with('classroom')->findOrFail($data['student_id']);
        $registry->subscribe($student, Carbon::parse($data['starts_on']), $data['allergies'] ?? null, $request->user(), $today);

        return redirect()->route('admin.cantine.inscrits')
            ->with('status', "{$student->full_name} est inscrit(e) à la cantine à partir du ".Carbon::parse($data['starts_on'])->format('d/m/Y').'.');
    }

    public function stop(Request $request, CanteenSubscription $subscription, CanteenRegistry $registry): RedirectResponse
    {
        $data = $request->validate([
            'last_day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Carbon::today()->copy()->startOfMonth()->toDateString()],
        ], [], ['last_day' => 'dernier jour']);

        $subscription->load('student');
        $registry->stop($subscription, Carbon::parse($data['last_day']), $request->user());

        return back()->with('status', $subscription->exists
            ? "Cantine de {$subscription->student->full_name} arrêtée après le ".Carbon::parse($data['last_day'])->format('d/m/Y').'.'
            : "Inscription de {$subscription->student->full_name} annulée (elle n'avait pas commencé).");
    }

    public function updateAllergies(Request $request, CanteenSubscription $subscription, CanteenRegistry $registry): RedirectResponse
    {
        $data = $request->validate(['allergies' => ['nullable', 'string', 'max:255']]);
        $registry->updateAllergies($subscription, $data['allergies'] ?? null);

        return back()->with('status', 'Allergies mises à jour pour '.$subscription->student->full_name.'.');
    }

    /** Pointage : choix de la classe, puis liste des inscrits du jour à cocher (écran mobile). */
    public function attendance(Request $request, ?Classroom $classroom = null): View
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']]);
        $day = $request->filled('date') ? Carbon::parse($request->string('date')) : Carbon::today();

        if (! $classroom) {
            $year = SchoolYear::current();
            $classes = Classroom::where('school_year_id', $year?->id)->orderBy('id')
                ->withCount([
                    'students as subscribed_count' => fn ($q) => $q->whereHas('canteenSubscriptions', fn ($s) => $s->activeOn($day)),
                    'students as served_count' => fn ($q) => $q->whereHas('canteenMeals', fn ($m) => $m->whereDate('date', $day->toDateString())),
                ])->get()->filter(fn ($c) => $c->subscribed_count > 0)->values();

            return view('admin.cantine.pointage-classes', [
                'day' => $day,
                'classes' => $classes,
                'menu' => CanteenMenu::whereDate('date', $day->toDateString())->first(),
                'isServiceDay' => CanteenCalendar::isServiceDay($day),
            ]);
        }

        $students = $this->subscribedIn($classroom, $day)
            ->with([
                'canteenSubscriptions' => fn ($q) => $q->activeOn($day),
                'canteenMeals' => fn ($q) => $q->whereDate('date', $day->toDateString()),
                'attendanceRecords' => fn ($q) => $q->whereDate('date', $day->toDateString()),
            ])
            ->orderBy('last_name')->orderBy('first_name')->get();

        return view('admin.cantine.pointage', [
            'day' => $day,
            'classroom' => $classroom,
            'students' => $students,
            'menu' => CanteenMenu::whereDate('date', $day->toDateString())->first(),
        ]);
    }

    public function saveAttendance(Request $request, Classroom $classroom): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.Carbon::today()->subDays(31)->toDateString()],
            'served' => ['nullable', 'array'],
            'served.*' => ['integer'],
        ], ['date.after_or_equal' => 'Le pointage ne peut plus être corrigé au-delà de 31 jours.']);

        $day = Carbon::parse($data['date']);
        $eligible = $this->subscribedIn($classroom, $day)->pluck('id');
        $served = $eligible->intersect(array_map('intval', $data['served'] ?? []))->values();

        DB::transaction(function () use ($day, $eligible, $served, $request) {
            CanteenMeal::whereDate('date', $day->toDateString())
                ->whereIn('student_id', $eligible->diff($served))->delete();
            $already = CanteenMeal::whereDate('date', $day->toDateString())->whereIn('student_id', $served)->pluck('student_id');
            foreach ($served->diff($already) as $id) {
                $meal = new CanteenMeal(['student_id' => $id, 'date' => $day->toDateString()]);
                $meal->served_by = $request->user()->id;
                $meal->save();
            }
        });

        return redirect()->route('admin.cantine.pointage', ['date' => $day->toDateString()])
            ->with('status', "{$classroom->name} : {$served->count()} repas servi(s) sur {$eligible->count()} inscrit(s) le ".$day->format('d/m').'.');
    }

    private function subscribedIn(Classroom $classroom, Carbon $day)
    {
        return Student::where('classroom_id', $classroom->id)
            ->whereHas('canteenSubscriptions', fn ($q) => $q->activeOn($day));
    }

    private function search($query, string $term): void
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr(trim($term), 0, 40)).'%';
        $query->where('students.first_name', 'like', $like)
            ->orWhere('students.last_name', 'like', $like)
            ->orWhere('students.matricule', 'like', $like);
    }
}
